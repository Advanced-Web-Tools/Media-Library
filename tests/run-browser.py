"""Run against: php -S 127.0.0.1:18766 tests/browser-fixture.php
Requires Google Chrome, Python 3 and the websockets package.
"""
import asyncio
import base64
import json
from pathlib import Path
import shutil
import struct
import subprocess
import tempfile
import time
import urllib.request
import zlib
import websockets


def fixtures():
    directory = Path(tempfile.gettempdir()) / 'media-browser-images'
    directory.mkdir(exist_ok=True)
    def chunk(kind, data):
        return struct.pack('!I', len(data)) + kind + data + struct.pack('!I', zlib.crc32(kind + data) & 0xffffffff)
    for index, (width, height) in enumerate([(640, 480), (480, 640), (800, 400), (550, 550), (640, 800)]):
        data = b''.join(b'\0' + bytes([(80 + index * 25 + y // 8) % 256, 130 + index * 15, 160 + index * 10]) * width for y in range(height))
        (directory / f'{index}.png').write_bytes(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('!2I5B', width, height, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(data)) + chunk(b'IEND', b''))


async def main():
    fixtures()
    profile = tempfile.mkdtemp(prefix='media-browser-cdp-')
    log = tempfile.TemporaryFile()
    process = subprocess.Popen(['google-chrome', '--headless', '--no-sandbox', '--disable-gpu', '--disable-background-networking', '--no-proxy-server', '--remote-debugging-port=18767', '--remote-debugging-address=127.0.0.1', '--window-size=1440,1100', f'--user-data-dir={profile}', 'about:blank'], stdout=subprocess.DEVNULL, stderr=log)
    try:
        for _ in range(60):
            try:
                pages = json.load(urllib.request.urlopen('http://127.0.0.1:18767/json/list', timeout=1))
                target = next(page for page in pages if page['type'] == 'page')
                break
            except Exception:
                await asyncio.sleep(.1)
        else:
            raise RuntimeError('Chrome debugging endpoint did not start.')
        async with websockets.connect(target['webSocketDebuggerUrl'], max_size=20000000) as socket:
            sequence = 0
            runtime_errors = []
            async def command(method, params=None):
                nonlocal sequence
                sequence += 1
                identity = sequence
                await socket.send(json.dumps({'id': identity, 'method': method, 'params': params or {}}))
                while True:
                    response = json.loads(await socket.recv())
                    if response.get('method') == 'Runtime.exceptionThrown':
                        runtime_errors.append(response['params']['exceptionDetails'].get('exception', {}).get('description', 'JavaScript exception'))
                    if response.get('id') == identity:
                        if 'error' in response:
                            raise RuntimeError(response['error'])
                        return response.get('result', {})
            await command('Page.enable')
            await command('Runtime.enable')
            for name, path in [('gallery', '/dashboard/media'), ('album', '/album-test'), ('albums', '/dashboard/album')]:
                runtime_errors.clear()
                await command('Page.navigate', {'url': 'http://127.0.0.1:18766' + path + '?test=1'})
                deadline = time.monotonic() + 50
                report = None
                while time.monotonic() < deadline:
                    result = await command('Runtime.evaluate', {'expression': "document.getElementById('browser-results')?.textContent || ''", 'returnByValue': True})
                    value = result.get('result', {}).get('value', '')
                    if value:
                        report = json.loads(value)
                        break
                    await asyncio.sleep(.1)
                screenshot = await command('Page.captureScreenshot', {'format': 'png'})
                Path(f'/tmp/media-{name}-browser.png').write_bytes(base64.b64decode(screenshot['data']))
                if not report:
                    raise RuntimeError(f'{name}: no browser report; runtime errors: {runtime_errors}')
                if report['errors'] or runtime_errors:
                    raise RuntimeError(f'{name}: {report["errors"]}; runtime errors: {runtime_errors}')
                print(f'PASS: {name} browser checks', flush=True)
    finally:
        process.terminate()
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
        shutil.rmtree(profile, ignore_errors=True)
        log.close()


asyncio.run(main())

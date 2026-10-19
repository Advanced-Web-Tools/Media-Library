@extends("Dashboard.views.templates.main")
@section("content")
<link rel="stylesheet" href="/awt_packages/MediaLibrary/views/assets/css/media-library.css">
<div id="media-library" class="dashboard-page" data-album="{{ $album?->id ?? '' }}" data-mode="{{ $mode }}">
    <header class="navbar border-bottom">
        <div class="container">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                <h1 class="navbar-brand m-0">{{ $name }}</h1>
                <div class="d-flex flex-wrap gap-1">
                    @if($mode === 'albums')
                    <button type="button" class="btn btn-outline-secondary" data-manage-albums><i class="fa-solid fa-folder-open" aria-hidden="true"></i> Manage albums</button>
                    @else
                    <button type="button" class="btn btn-outline-secondary" data-open="create-album-dialog"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> New album</button>
                    @endif
                    <button type="button" class="btn btn-primary" data-open="upload-dialog"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> Upload</button>
                </div>
            </div>
        <nav class="nav-tabs" aria-label="Media library">
            <a href="/dashboard/media" @if($mode === 'media') aria-current="page" @endif>All files</a>
            <a href="/dashboard/album" @if($mode !== 'media') aria-current="page" @endif>Albums</a>
        </nav>
        </div>
    </header>
    <div class="container py-4">
        @if($album)
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <a href="/dashboard/album" class="btn btn-ghost btn-sm"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> All albums</a>
                <div class="d-flex gap-1">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-open="add-items-dialog"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add existing files</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-manage-album="{{ $album->id }}"><i class="fa-solid fa-folder-open" aria-hidden="true"></i> Manage album</button>
                </div>
            </div>
        @endif
    <p id="page-status" class="text-small text-danger" role="status" aria-live="polite"></p>
    @if($mode === 'albums')
        <div class="media-album-grid" id="album-grid">
            @foreach($albums as $entry)
                @if($entry['count'] > 0)
                <a data-id="{{ $entry['id'] }}" class="media-album text-body" href="/dashboard/album/{{ $entry['id'] }}" aria-label="{{ $entry['name'] }} ({{ $entry['count'] }} files)">
                    <div class="media-album-cover">
                    <span class="badge media-album-count" title="Files"><i class="fa-regular fa-file" aria-hidden="true"></i> {{ $entry['count'] }}</span>
                    <div class="media-album-stack" aria-hidden="true">
                        @foreach(array_reverse($entry['previews']) as $preview)
                            <div class="media-album-preview">
                                @if($preview['kind'] === 'image')
                                    <img src="{{ $preview['source'] }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <i class="fa-solid {{ $preview['kind'] === 'video' ? 'fa-film' : ($preview['kind'] === 'audio' ? 'fa-music' : 'fa-file-lines') }} text-muted h1" aria-hidden="true"></i>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="media-album-title text-center"><span class="fw-semibold">{{ $entry['name'] }}</span></div>
                    </div>
                </a>
                @endif
            @endforeach
        </div>
            <div @if(count($albums) > 0) hidden @endif id="albums-empty" class="card text-center py-5"><i class="fa-regular fa-folder-open h1 text-muted" aria-hidden="true"></i><h2 class="h4">No albums with files yet</h2><p class="text-muted">Upload or add files to an album to show it here.</p></div>
    @else
        <div class="card-header media-toolbar">
            <label class="flex-grow-1" for="media-search"><span class="visually-hidden">Search files</span><input id="media-search" type="search" class="form-control" placeholder="Search filenames" autocomplete="off"></label>
            <label for="media-filter" class="visually-hidden">File type</label>
            <select id="media-filter" class="form-select"><option value="">All files</option><option value="image">Images</option><option value="video">Video</option><option value="audio">Audio</option><option value="document">Documents</option></select>
            <button type="button" id="bulk-toggle" class="btn btn-outline-secondary" aria-pressed="false" aria-controls="bulk-toolbar"><i class="fa-regular fa-square-check" aria-hidden="true"></i> Bulk actions</button>
        </div>
        <div id="bulk-toolbar" class="media-bulk-toolbar bg-surface rounded p-2 mb-2" hidden>
            <span id="bulk-count" class="fw-semibold" role="status" aria-live="polite">0 selected</span>
            <button type="button" id="bulk-select-loaded" class="btn btn-ghost btn-sm">Select loaded files</button>
            <button type="button" id="bulk-clear" class="btn btn-ghost btn-sm">Clear selection</button>
            <div class="media-bulk-actions d-flex flex-wrap gap-1">
                <button type="button" id="bulk-add-album" class="btn btn-outline-secondary btn-sm" disabled><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> {{ $album ? 'Move to album' : 'Add to album' }}</button>
                @if($album)
                    <button type="button" id="bulk-remove-album" class="btn btn-outline-secondary btn-sm" disabled><i class="fa-solid fa-folder-minus" aria-hidden="true"></i> Remove from album</button>
                @endif
                <button type="button" id="bulk-create-album" class="btn btn-outline-secondary btn-sm" disabled><i class="fa-solid fa-plus" aria-hidden="true"></i> Create album with selected</button>
                <button type="button" id="bulk-delete" class="btn btn-danger btn-sm media-delete-action" disabled><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete</button>
            </div>
            <p class="text-small text-muted m-0">Select files using their checkboxes. Selection is kept while searching and loading more files.</p>
        </div>
        <div class="media-grid" id="media-grid">
            @foreach($items as $item)
                <article class="media-tile" data-id="{{ $item['id'] }}" data-kind="{{ $item['kind'] }}" data-name="{{ $item['name'] }}">
                    <button type="button" class="media-tile-open text-body" data-item="{{ $item['id'] }}" aria-label="Open {{ $item['name'] }}">
                        <div class="media-thumbnail bg-light">
                            @if($item['kind'] === 'image')
                                <img src="{{ $item['source'] }}" alt="{{ $item['name'] }}" loading="lazy" decoding="async">
                            @elseif($item['kind'] === 'video')
                                <video src="{{ $item['source'] }}" preload="metadata" muted playsinline aria-hidden="true"></video><i class="media-type-icon fa-solid fa-circle-play" aria-hidden="true"></i>
                            @else
                                <i class="fa-solid {{ $item['kind'] === 'audio' ? 'fa-music' : 'fa-file-lines' }} h1 text-muted" aria-hidden="true"></i>
                            @endif
                        </div>
                        <div class="media-tile-caption text-start"><span class="d-block fw-semibold media-filename">{{ $item['name'] }}</span><span class="text-small text-muted">{{ strtoupper($item['extension']) }} · {{ number_format($item['size'] / 1024, 1) }} KB</span></div>
                    </button>
                </article>
            @endforeach
        </div>
        <div id="media-empty" class="card text-center py-5" {{ count($items) > 0 ? 'hidden' : '' }}><i class="fa-regular fa-images h1 text-muted" aria-hidden="true"></i><h2 class="h4">No files to show</h2><p class="text-muted">Upload files, add existing ones to this album, or change your filter.</p></div>
    @endif
        <button type="button" id="page-more" class="btn btn-ghost w-100 my-3" {{ $pageState['has_more'] ? '' : 'hidden' }}>Load more</button>
    </div>
</div>

<dialog id="item-dialog" class="modal scrollbar-subtle media-detail-dialog" aria-labelledby="item-title">
    <header class="modal-header"><h2 id="item-title" class="h3 m-0">File details</h2><button class="btn btn-ghost btn-icon" type="button" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <div class="modal-body media-detail-layout">
        <div id="item-preview" class="media-detail-preview"></div>
        <div class="min-w-0 media-detail-sidebar scrollbar-subtle">
            <dl id="item-summary" class="media-info media-summary"></dl>
            <div class="mt-3">
                <span class="form-label d-block">Image link</span>
                <div class="d-flex align-items-center gap-1 min-w-0">
                    <a id="item-link" class="text-small media-link" target="_blank" rel="noopener"></a>
                    <button id="item-copy-link" type="button" class="btn btn-ghost btn-icon" aria-label="Copy image link" title="Copy image link" disabled><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
                </div>
                <span id="item-copy-status" class="text-small text-muted" role="status" aria-live="polite"></span>
            </div>
            <section class="mt-4" aria-labelledby="item-uploader-heading">
                <h3 id="item-uploader-heading" class="form-label">Uploader</h3>
                <div id="item-uploader" class="sidebar-user"></div>
            </section>
            <details id="item-metadata" class="mt-4">
                <summary class="fw-semibold">Extended metadata</summary>
                <dl id="item-info" class="media-info"></dl>
            </details>
        <form id="item-edit-form" hidden><label for="item-name" class="form-label">Filename</label><input class="form-control" id="item-name" name="name" maxlength="255" required><button class="btn btn-primary mt-2" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Save name</button></form>
        <form id="item-album-form" class="mt-3"><label for="item-album" class="form-label">{{ $album ? 'Move to album' : 'Add to album' }}</label><input id="item-album" name="album_id" type="hidden" required><button type="button" id="item-album-choice" class="btn btn-outline-secondary" data-album-target="item-album">Choose album</button><button class="btn btn-outline-secondary mt-2" type="submit"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> {{ $album ? 'Move' : 'Add' }}</button></form>
    </div></div>
    <p class="px-3 text-small text-danger" id="item-status" role="status" aria-live="polite"></p>
    <footer class="modal-footer">
        <div class="d-flex flex-wrap gap-1">
            <button class="btn btn-outline-secondary" type="button" id="item-edit"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button>
            @if($album)
                <button class="btn btn-ghost" type="button" id="item-remove"><i class="fa-solid fa-folder-minus" aria-hidden="true"></i> Remove from album</button>
            @endif
            <a id="item-download" class="btn btn-ghost" download><i class="fa-solid fa-download" aria-hidden="true"></i> Download</a>
        </div>
        <button class="btn btn-danger media-delete-action" type="button" id="item-delete"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete</button>
    </footer>
</dialog>

<dialog id="upload-dialog" class="modal scrollbar-subtle" aria-labelledby="upload-title">
    <header class="modal-header"><h2 id="upload-title" class="h3 m-0">Upload files</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <form id="upload-form" enctype="multipart/form-data">
        <div class="modal-body"><button type="button" id="upload-drop" class="card text-center py-5 d-block w-100" aria-controls="upload-files" aria-label="Drop files here or open file picker"><i class="fa-solid fa-cloud-arrow-up h1 text-primary" aria-hidden="true"></i><span class="d-block fw-semibold">Drag and drop files here</span><span class="d-block text-small text-muted">Images, video, audio and documents · Multiple files supported</span></button><input id="upload-files" type="file" name="files[]" multiple hidden accept=".jpg,.jpeg,.png,.gif,.webp,.avif,.mp4,.webm,.mov,.mp3,.wav,.ogg,.m4a,.pdf,.txt,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp">
        <div id="upload-queue-panel" class="media-queue-panel scrollbar-subtle"><ul id="upload-queue" class="list-group mt-2" aria-label="Selected files"></ul><button type="button" id="queue-more" class="btn btn-ghost w-100" hidden>Load more</button></div>
        <label for="upload-album" class="form-label mt-3">Album (optional)</label><input type="hidden" id="upload-album" name="album_id" value="{{ $album?->id ?? '' }}"><button type="button" id="upload-album-choice" class="btn btn-outline-secondary" data-album-target="upload-album">{{ $album?->name ?? 'No album' }}</button>
        <progress id="upload-progress" class="w-100 mt-3" max="100" value="0" hidden aria-label="Upload progress"></progress><p id="upload-status" class="text-small mt-2" role="status" aria-live="polite"></p></div>
        <footer class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-close>Close</button><button type="submit" class="btn btn-primary"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload selected files</button></footer>
    </form>
</dialog>
<dialog id="create-album-dialog" class="modal scrollbar-subtle" aria-labelledby="create-album-title"><header class="modal-header"><h2 class="h3 m-0" id="create-album-title">Create album</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header><form id="create-album-form"><div class="modal-body"><label class="form-label" for="album-name">Name</label><input id="album-name" class="form-control" name="name" maxlength="255" required><p class="text-small text-danger" role="status"></p></div><footer class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-close>Cancel</button><button type="submit" class="btn btn-primary">Create album</button></footer></form></dialog>
<dialog id="album-manager-dialog" class="modal scrollbar-subtle media-picker-dialog" aria-labelledby="album-manager-title">
    <header class="modal-header"><div><button type="button" id="album-manager-back" class="btn btn-ghost btn-sm" hidden><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to explore</button><h2 id="album-manager-title" class="h3 m-0">Manage albums</h2></div><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <div id="album-manager-explore">
        <div class="modal-body media-picker-body scrollbar-subtle"><div class="d-flex gap-2 mb-3"><input id="manage-search" class="form-control" type="search" placeholder="Search albums" aria-label="Search all albums"><button type="button" class="btn btn-outline-secondary" data-open="create-album-dialog"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> New album</button></div><div id="manage-grid" class="media-picker-grid"></div><button type="button" id="manage-more" class="btn btn-ghost w-100 mt-2">Load more</button><p id="manage-status" class="text-small text-danger" role="status"></p></div>
        <footer class="modal-footer"><span id="manage-count" class="text-small text-muted">Select albums to manage</span><button type="button" id="manage-edit" class="btn btn-outline-secondary" hidden><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button><button type="button" id="manage-delete" class="btn btn-danger media-delete-action" hidden><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete</button></footer>
    </div>
    <form id="album-edit-form" hidden><div class="modal-body"><label for="album-edit-name" class="form-label">Name</label><input id="album-edit-name" class="form-control" name="name" maxlength="255" required>
        <label for="album-cover-image" class="form-label mt-3">Cover image</label><input type="hidden" id="album-cover-image" name="cover_image_id">
        <button type="button" id="cover-choice" class="btn btn-outline-secondary" data-open="cover-picker-dialog">Automatic (latest file)</button>
        <p class="text-small text-danger" role="status" aria-live="polite"></p></div><footer class="modal-footer"><button type="submit" class="btn btn-primary">Save</button><button type="button" id="album-delete" class="btn btn-danger media-delete-action"><i class="fa-solid fa-trash" aria-hidden="true"></i> Delete album</button></footer></form>
</dialog>
@if($album)
<dialog id="add-items-dialog" class="modal scrollbar-subtle media-picker-dialog" aria-labelledby="add-items-title">
    <header class="modal-header"><h2 class="h3 m-0" id="add-items-title">Add existing files</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <form id="add-items-form">
        <div class="modal-body media-picker-body scrollbar-subtle">
            <label for="add-items-search" class="visually-hidden">Search files</label><input id="add-items-search" class="form-control mb-3" type="search" placeholder="Search files" autocomplete="off">
            <div id="add-items-grid" class="media-picker-grid"></div><button type="button" id="add-items-more" class="btn btn-ghost w-100 mt-2">Load more</button>
            <p id="add-items-status" class="text-small text-danger" role="status"></p>
        </div>
        <footer class="modal-footer"><span id="add-items-count" class="text-small text-muted">0 selected</span><button type="submit" class="btn btn-primary">Add selected files</button></footer>
    </form>
</dialog>
@endif
<dialog id="cover-picker-dialog" class="modal scrollbar-subtle media-picker-dialog" aria-labelledby="cover-picker-title">
    <header class="modal-header"><h2 id="cover-picker-title" class="h3 m-0">Cover image</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <div class="modal-body media-picker-body scrollbar-subtle"><input id="cover-search" class="form-control mb-3" type="search" placeholder="Search images" aria-label="Search cover images"><button type="button" id="cover-automatic" class="btn btn-ghost mb-3">Automatic (latest file)</button><div id="cover-grid" class="media-picker-grid"></div><button type="button" id="cover-more" class="btn btn-ghost w-100 mt-2">Load more</button><p id="cover-status" class="text-small text-danger" role="status"></p></div>
</dialog>
<dialog id="album-picker-dialog" class="modal scrollbar-subtle media-picker-dialog" aria-labelledby="album-picker-title">
    <header class="modal-header"><h2 id="album-picker-title" class="h3 m-0">Choose album</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <div class="modal-body media-picker-body scrollbar-subtle"><input id="album-picker-search" class="form-control mb-3" type="search" placeholder="Search albums" aria-label="Search albums"><button type="button" id="album-picker-none" class="btn btn-ghost mb-3">No album</button><div id="album-picker-grid" class="media-picker-grid"></div><button type="button" id="album-picker-more" class="btn btn-ghost w-100 mt-2">Load more</button><p id="album-picker-status" class="text-small text-danger" role="status"></p></div>
</dialog>
<script type="application/json" id="media-state">{!! json_encode(['page' => $pageState, 'upload' => $uploadOptions], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
@if($mode !== 'albums')
<dialog id="bulk-album-dialog" class="modal scrollbar-subtle" aria-labelledby="bulk-album-title">
    <header class="modal-header"><h2 id="bulk-album-title" class="h3 m-0">{{ $album ? 'Move selected files to album' : 'Add selected files to album' }}</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <form id="bulk-album-form"><div class="modal-body"><input type="hidden" id="bulk-album" name="album_id"><button type="button" id="bulk-album-choice" class="btn btn-outline-secondary" data-album-target="bulk-album">Choose album</button><p class="text-small text-danger" role="status"></p></div><footer class="modal-footer"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button type="submit" class="btn btn-primary">{{ $album ? 'Move selected files' : 'Add selected files' }}</button></footer></form>
</dialog>
@endif
<dialog id="confirm-dialog" class="modal scrollbar-subtle" aria-labelledby="confirm-title" aria-describedby="confirm-message">
    <header class="modal-header"><h2 id="confirm-title" class="h3 m-0">Confirm action</h2><button type="button" class="btn btn-ghost btn-icon" data-close aria-label="Close"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></header>
    <div class="modal-body"><p id="confirm-message" class="m-0"></p></div>
    <footer class="modal-footer"><button type="button" id="confirm-cancel" class="btn btn-outline-secondary" data-close>Cancel</button><button type="button" id="confirm-accept" class="btn btn-danger media-delete-action"><i class="fa-solid fa-trash" aria-hidden="true"></i> <span id="confirm-label">Delete</span></button></footer>
</dialog>
<form id="media-csrf" hidden>@csrf</form>
<script src="/awt_packages/MediaLibrary/views/assets/js/media-images.js" defer></script>
<script src="/awt_packages/MediaLibrary/views/assets/js/media-library.js" defer></script>
@endsection

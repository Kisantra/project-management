<!-- Web Application Manifest -->
@php
    $icon = last($config['icons']);
    $customIcon = \App\Http\Controllers\PwaManifestController::uploadedIcon($icon) ? $icon['src'] : null;
@endphp
<link rel="manifest" href="{{ route('pwa.manifest', absolute: false) }}">
<!-- Chrome for Android theme color -->
<meta name="theme-color" content="{{ $config['theme_color'] }}">

<!-- Add to homescreen for Chrome on Android -->
<meta name="mobile-web-app-capable" content="{{ $config['display'] == 'standalone' ? 'yes' : 'no' }}">
<meta name="application-name" content="{{ $config['short_name'] }}">
<link id="kis-pwa-icon" rel="icon" sizes="512x512" href="{{ $customIcon ?? '/images/pwa/project-blue/icon-512.png' }}">

<!-- Add to homescreen for Safari on iOS -->
<meta name="apple-mobile-web-app-capable" content="{{ $config['display'] == 'standalone' ? 'yes' : 'no' }}">
<meta name="apple-mobile-web-app-status-bar-style" content="{{  $config['status_bar'] }}">
<meta name="apple-mobile-web-app-title" content="{{ $config['short_name'] }}">
<link rel="apple-touch-icon" href="{{ $customIcon ?? '/images/pwa/project-blue/apple-touch-icon.png' }}">


{{-- Use a custom launch image only when the uploaded file is available. --}}
@foreach ([
    '640x1136' => '(device-width: 320px) and (device-height: 568px) and (-webkit-device-pixel-ratio: 2)',
    '750x1334' => '(device-width: 375px) and (device-height: 667px) and (-webkit-device-pixel-ratio: 2)',
    '1242x2208' => '(device-width: 621px) and (device-height: 1104px) and (-webkit-device-pixel-ratio: 3)',
    '1125x2436' => '(device-width: 375px) and (device-height: 812px) and (-webkit-device-pixel-ratio: 3)',
    '828x1792' => '(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 2)',
    '1242x2688' => '(device-width: 414px) and (device-height: 896px) and (-webkit-device-pixel-ratio: 3)',
    '1536x2048' => '(device-width: 768px) and (device-height: 1024px) and (-webkit-device-pixel-ratio: 2)',
    '1668x2224' => '(device-width: 834px) and (device-height: 1112px) and (-webkit-device-pixel-ratio: 2)',
    '1668x2388' => '(device-width: 834px) and (device-height: 1194px) and (-webkit-device-pixel-ratio: 2)',
    '2048x2732' => '(device-width: 1024px) and (device-height: 1366px) and (-webkit-device-pixel-ratio: 2)',
] as $size => $media)
    @php $splash = $config['splash'][$size] ?? ''; @endphp
    @if (str_starts_with($splash, '/storage/') && is_file(public_path($splash)))
        <link rel="apple-touch-startup-image" media="{{ $media }}" href="{{ $splash }}">
    @endif
@endforeach

<!-- Tile for Win8 -->
<meta name="msapplication-TileColor" content="{{ $config['background_color'] }}">
<meta name="msapplication-TileImage" content="{{ $customIcon ?? '/images/pwa/project-blue/icon-512.png' }}">

<script type="text/javascript">
    // Initialize the service worker
    if ('serviceWorker' in navigator) {
        window.kisantraPushWorker = navigator.serviceWorker.register('/kisantra-sw.js?v={{ substr(hash_file('sha256', public_path('kisantra-sw.js')), 0, 16) }}', {
            scope: '/', updateViaCache: 'none'
        }).catch(function (error) {
            console.warn('Project: service worker gagal dipasang.', error);
            return null;
        });
    }
</script>

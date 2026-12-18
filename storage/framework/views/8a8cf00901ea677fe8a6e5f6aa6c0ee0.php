<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#2A338F">

    <title inertia><?php echo e(config('app.name', 'ERIS')); ?></title>
    <meta name="description" content="Examination-Related Information System of the Civil Service Commission Regional Office VIII.">

    <link rel="icon" href="/favicon.ico" sizes="any">

    
    <style>@layer theme, base, components, utilities; <?php echo preg_replace(['!/\*.*?\*/!s', '/\s+/'], ['', ' '], file_get_contents(resource_path('css/boot.css'))); ?></style>

    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <?php echo e(Illuminate\Support\Facades\Vite::fonts()); ?>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
    <?php $__inertiaSsrResponse = app(\Inertia\Ssr\SsrState::class)->setPage($page)->dispatch();  if ($__inertiaSsrResponse) { echo $__inertiaSsrResponse->head; } ?>
</head>
<body class="bg-surface-muted font-sans text-text antialiased">
    <?php if(($page['component'] ?? null) === 'Auth/ImisSso'): ?>
        
        <div id="boot-preloader" data-instant class="imis-tr" role="status" aria-live="polite" aria-busy="true">
            <div class="imis-tr__card">
                <div class="imis-tr__rings" aria-hidden="true">
                    <svg class="imis-tr__ring-outer" viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="10" class="imis-tr__track" stroke-width="2.5" />
                        <circle cx="12" cy="12" r="10" class="imis-tr__arc--navy" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="62.832" stroke-dashoffset="20" />
                    </svg>
                    <svg class="imis-tr__ring-inner" viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="8" class="imis-tr__track" stroke-width="1.5" />
                        <circle cx="12" cy="12" r="8" class="imis-tr__arc--red" stroke-width="1.5" stroke-linecap="round" stroke-dasharray="50.265" stroke-dashoffset="15" />
                    </svg>
                    <img src="/images/brand/CSC-IMIS.png" class="imis-tr__logo" alt="" draggable="false">
                </div>
                <div class="imis-tr__msg"><span class="imis-tr__lead">Opening</span> Examination-Related Information System</div>
                <div class="imis-tr__sub">Signing you in from IMIS</div>
                <div class="imis-tr__dots" aria-hidden="true"><span class="is-active"></span><span></span><span></span></div>
            </div>
        </div>
    <?php else: ?>
        
        <div id="boot-preloader" class="imis-preloader" role="status" aria-live="polite" aria-busy="true" aria-label="ERIS is loading. Please wait.">
            <div class="imis-preloader__logo-wrap" aria-hidden="true">
                <img src="/images/brand/CSC-IMIS.png" class="imis-preloader__logo" alt="" draggable="false">
            </div>
            <div aria-hidden="true">
                <span class="imis-preloader__agency-main">Civil Service Commission</span>
                <span class="imis-preloader__agency-sub">Regional Office VIII</span>
                <span class="imis-preloader__product">Examination-Related Information System</span>
            </div>
            <div class="imis-preloader__divider" aria-hidden="true"></div>
            <p class="imis-preloader__label" aria-hidden="true">
                <span>Loading</span>
                <span class="imis-preloader__dots"><span></span><span></span><span></span></span>
            </p>
            <div class="imis-preloader__bar-wrap" aria-hidden="true">
                <div class="imis-preloader__bar"></div>
            </div>
        </div>
        
        <script>window.__bootAt = performance.now();</script>
    <?php endif; ?>
    <?php $__inertiaSsrResponse = app(\Inertia\Ssr\SsrState::class)->setPage($page)->dispatch();  if ($__inertiaSsrResponse) { echo $__inertiaSsrResponse->body; } else { ?><script data-page="app" type="application/json"><?php echo json_encode($page, JSON_HEX_TAG); ?></script><div id="app"></div><?php } ?>
</body>
</html>
<?php /**PATH C:\xampp\htdocs\new-eris\resources\views/app.blade.php ENDPATH**/ ?>
<?php

/*
|--------------------------------------------------------------------------
| ConvHighlight module: register routes
|--------------------------------------------------------------------------
*/

if (!app()->routesAreCached()) {
    require __DIR__.'/Http/routes.php';
}

<?php

Route::group(['middleware' => ['web', 'auth'], 'prefix' => \Helper::getSubdirectory(), 'namespace' => 'Modules\ConvHighlight\Http\Controllers'], function () {
    // Called by the browser (navigator.sendBeacon) when the user leaves a conversation page.
    Route::post('/convhighlight/leave', 'ConvHighlightController@leave')->name('convhighlight.leave');
    // Polled by the conversations list to keep the highlight in sync with the server.
    Route::get('/convhighlight/viewers', 'ConvHighlightController@viewers')->name('convhighlight.viewers');
});

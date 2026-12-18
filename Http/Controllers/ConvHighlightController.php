<?php

namespace Modules\ConvHighlight\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ConvHighlightController extends Controller
{
    /**
     * User left the conversation page (closed the tab, went back to the list, opened another page).
     *
     * FreeScout itself notices this only via cron (freescout:check-conv-viewers, once a minute),
     * so other users would see "is viewing" for up to ~1 minute. Here we do the same thing as
     * the cron command does, but immediately and only for the current user.
     */
    public function leave(Request $request)
    {
        $conversation_id = (int)$request->input('conversation_id');
        $user = auth()->user();
        if ($conversation_id <= 0 || !$user) {
            return response('', 204);
        }

        $cache_key = 'conv_view';
        $cache_data = \Cache::get($cache_key);

        if (!is_array($cache_data)
            || empty($cache_data[$conversation_id])
            || !is_array($cache_data[$conversation_id])
            || !array_key_exists($user->id, $cache_data[$conversation_id])
        ) {
            // Not registered as a viewer: nothing to do.
            return response('', 204);
        }

        $viewer = $cache_data[$conversation_id][$user->id];

        unset($cache_data[$conversation_id][$user->id]);
        if (empty($cache_data[$conversation_id])) {
            unset($cache_data[$conversation_id]);
        }
        \Cache::put($cache_key, $cache_data, 20 /*minutes*/);
        \Cache::forget('conv_view_'.$user->id.'_'.$conversation_id);

        // Let other users know (list highlight and avatars inside the conversation).
        event(new \App\Events\RealtimeConvViewFinish([
            'conversation_id' => $conversation_id,
            'user_id'         => $user->id,
        ]));

        // The same action the cron command fires (used e.g. by time tracking modules).
        $seconds = 0;
        if (is_array($viewer) && !empty($viewer['t'])) {
            try {
                $seconds = Carbon::now()->diffInSeconds(Carbon::createFromFormat('Y-m-d H:i:s', $viewer['t']));
            } catch (\Exception $e) {
                $seconds = 0;
            }
        }
        \Eventy::action('conversation.view.finish', $conversation_id, $user->id, $seconds);

        return response('', 204);
    }
}

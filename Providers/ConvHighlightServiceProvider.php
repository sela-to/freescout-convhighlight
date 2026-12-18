<?php

namespace Modules\ConvHighlight\Providers;

use Illuminate\Support\ServiceProvider;

if (!defined('CONVHIGHLIGHT_MODULE')) {
    define('CONVHIGHLIGHT_MODULE', 'convhighlight');
}

class ConvHighlightServiceProvider extends ServiceProvider
{
    /**
     * Viewers which are older than this are considered stale
     * (the same threshold as in App\Conversation::getViewersInfo()).
     */
    const STALE_SECONDS = 30;

    /**
     * Per-request caches.
     */
    protected static $conv_view = null;
    protected static $users = [];

    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;

    public function boot()
    {
        $this->hooks();
    }

    public function register()
    {
    }

    /**
     * Module hooks.
     */
    public function hooks()
    {
        // Automatic updates: once a day check GitHub Releases (latestVersionUrl in module.json)
        // and install a newer version if there is one. Requires the FreeScout cron (schedule:run).
        \Eventy::addFilter('schedule', function ($schedule) {
            $schedule->command('freescout:module-update '.CONVHIGHLIGHT_MODULE)
                ->dailyAt('04:17')
                ->withoutOverlapping();

            return $schedule;
        });

        // CSS.
        \Eventy::addFilter('stylesheets', function ($styles) {
            $styles[] = \Module::getPublicPath(CONVHIGHLIGHT_MODULE).'/css/module.css';

            return $styles;
        });

        // JS.
        \Eventy::addFilter('javascripts', function ($javascripts) {
            $javascripts[] = \Module::getPublicPath(CONVHIGHLIGHT_MODULE).'/js/module.js';

            return $javascripts;
        });

        // Add classes to the row of a conversation which somebody else is viewing or replying to.
        // The output goes into the class="" attribute of the <tr>.
        \Eventy::addAction('conversations_table.row_class', function ($conversation) {
            $viewers = self::getViewers($conversation->id);
            if (!$viewers) {
                return;
            }
            $classes = ' chl-busy';
            foreach ($viewers as $viewer) {
                if ($viewer['replying']) {
                    $classes .= ' chl-replying';
                    break;
                }
            }
            echo $classes.' ';
        });

        // Label with names of the users who are viewing / replying, shown before the subject.
        // The container is always printed (empty when nobody is there), so that JS can fill it in real time.
        \Eventy::addAction('conversations_table.before_subject', function ($conversation) {
            $html = '';
            foreach (self::getViewers($conversation->id) as $viewer) {
                $html .= self::viewerHtml($viewer['user_id'], $viewer['name'], $viewer['replying']);
            }
            echo '<span class="chl-pill">'.$html.'</span>';
        });
    }

    /**
     * HTML of a single viewer inside the label.
     * Must stay in sync with viewerHtml() in Public/js/module.js.
     */
    public static function viewerHtml($user_id, $name, $replying)
    {
        $text = $replying
            ? __(':user is replying', ['user' => $name])
            : __(':user is viewing', ['user' => $name]);

        return '<span class="chl-viewer'.($replying ? ' chl-viewer-replying' : '').'"'
            .' data-user-id="'.(int)$user_id.'" data-replying="'.($replying ? '1' : '0').'">'
            .e($text)
            .'</span>';
    }

    /**
     * Users (except the current one) who are viewing or replying to the conversation right now.
     * Replying users go first.
     */
    public static function getViewers($conversation_id)
    {
        if (self::$conv_view === null) {
            self::$conv_view = \Cache::get('conv_view');
            if (!is_array(self::$conv_view)) {
                self::$conv_view = [];
            }
        }
        if (empty(self::$conv_view[$conversation_id]) || !is_array(self::$conv_view[$conversation_id])) {
            return [];
        }

        $auth_user_id = auth()->id();
        // Dates have 'Y-m-d H:i:s' format, so they can be compared as strings.
        $min_date = \Carbon\Carbon::now()->subSeconds(self::STALE_SECONDS)->toDateTimeString();

        $replying = [];
        $viewing = [];
        foreach (self::$conv_view[$conversation_id] as $user_id => $data) {
            if ($user_id == $auth_user_id
                || !is_array($data)
                || empty($data['t'])
                || $data['t'] < $min_date
            ) {
                continue;
            }
            $user = self::getUser($user_id);
            if (!$user) {
                continue;
            }
            $item = [
                'user_id'  => (int)$user_id,
                'name'     => $user->getFullName(),
                'replying' => !empty($data['r']),
            ];
            if ($item['replying']) {
                $replying[] = $item;
            } else {
                $viewing[] = $item;
            }
        }

        return array_merge($replying, $viewing);
    }

    protected static function getUser($user_id)
    {
        if (!array_key_exists($user_id, self::$users)) {
            self::$users[$user_id] = \App\User::select(['id', 'first_name', 'last_name'])->find($user_id);
        }

        return self::$users[$user_id];
    }
}

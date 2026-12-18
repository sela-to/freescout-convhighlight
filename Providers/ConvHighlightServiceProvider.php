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

    /**
     * Name of the option with colours chosen in Manage → Settings → ConvHighlight.
     */
    const OPTION_COLORS = 'convhighlight_colors';

    /**
     * Automatic refresh of the conversations list: on/off and interval in seconds.
     */
    const OPTION_AUTO_REFRESH = 'convhighlight_auto_refresh';
    const OPTION_REFRESH_INTERVAL = 'convhighlight_refresh_interval';
    const DEFAULT_REFRESH_INTERVAL = 30;
    public static $refresh_intervals = [10, 15, 30, 60];

    /**
     * Default colours: the same as in Public/css/module.css.
     * bg = row background, bar = bar on the left edge, accent = bar + label with names.
     */
    public static $default_colors = [
        'light_active_bg'     => '#d6e4ff',
        'light_active_bar'    => '#1d4ed8',
        'light_busy_bg'       => '#fff1b8',
        'light_busy_accent'   => '#f59e0b',
        'light_reply_bg'      => '#ffe27a',
        'light_reply_accent'  => '#d97706',
        'dark_active_bg'      => '#1d3466',
        'dark_active_bar'     => '#3b82f6',
        'dark_busy_bg'        => '#3d3210',
        'dark_busy_accent'    => '#facc15',
        'dark_reply_bg'       => '#523f0c',
        'dark_reply_accent'   => '#fbbf24',
    ];

    public function boot()
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'convhighlight');
        $this->loadJsonTranslationsFrom(__DIR__.'/../Resources/lang');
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

        // Colours chosen in the settings.
        \Eventy::addAction('layout.head', function () {
            echo self::colorsStyle();
            // Tells module.js to refresh the conversations list automatically.
            if (auth()->check() && \Option::get(self::OPTION_AUTO_REFRESH)) {
                echo '<meta name="convhighlight-refresh" content="'.(int)self::getRefreshInterval().'">'."\n";
            }
        });

        // Settings section: Manage → Settings → ConvHighlight.
        \Eventy::addFilter('settings.sections', function ($sections) {
            $sections[CONVHIGHLIGHT_MODULE] = ['title' => __('Highlighting'), 'icon' => 'tint', 'order' => 550];

            return $sections;
        });

        \Eventy::addFilter('settings.section_settings', function ($settings, $section) {
            if ($section != CONVHIGHLIGHT_MODULE) {
                return $settings;
            }
            $settings[self::OPTION_COLORS] = self::getColors();
            $settings[self::OPTION_AUTO_REFRESH] = (int)\Option::get(self::OPTION_AUTO_REFRESH);
            $settings[self::OPTION_REFRESH_INTERVAL] = self::getRefreshInterval();

            return $settings;
        }, 20, 2);

        \Eventy::addFilter('settings.section_params', function ($params, $section) {
            if ($section != CONVHIGHLIGHT_MODULE) {
                return $params;
            }
            $params['template_vars'] = [
                'default_colors'    => self::$default_colors,
                'refresh_intervals' => self::$refresh_intervals,
            ];
            $params['validator_rules'] = [
                'settings.'.self::OPTION_COLORS.'.*' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
            ];

            return $params;
        }, 20, 2);

        \Eventy::addFilter('settings.view', function ($view, $section) {
            if ($section != CONVHIGHLIGHT_MODULE) {
                return $view;
            }

            return 'convhighlight::settings';
        }, 20, 2);

        // Store only known keys with valid values.
        \Eventy::addFilter('settings.before_save', function ($request, $section, $settings) {
            if ($section != CONVHIGHLIGHT_MODULE) {
                return $request;
            }
            $input = $request->settings[self::OPTION_COLORS] ?? [];
            $colors = [];
            foreach (self::$default_colors as $key => $default) {
                $value = is_array($input) ? self::sanitizeColor($input[$key] ?? null) : null;
                // Keep only values which differ from the defaults.
                if ($value && $value != $default) {
                    $colors[$key] = $value;
                }
            }
            $all = $request->settings ?: [];
            if (isset($all[self::OPTION_REFRESH_INTERVAL])
                && !in_array((int)$all[self::OPTION_REFRESH_INTERVAL], self::$refresh_intervals)
            ) {
                $all[self::OPTION_REFRESH_INTERVAL] = self::DEFAULT_REFRESH_INTERVAL;
            }
            if ($colors) {
                $all[self::OPTION_COLORS] = $colors;
            } else {
                unset($all[self::OPTION_COLORS]);
            }
            $request->merge(['settings' => $all]);

            return $request;
        }, 20, 3);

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
     * Colours: defaults merged with the ones chosen in the settings.
     */
    public static function getColors()
    {
        $saved = \Option::get(self::OPTION_COLORS, []);
        $colors = self::$default_colors;
        if (is_array($saved)) {
            foreach ($colors as $key => $default) {
                $value = self::sanitizeColor($saved[$key] ?? null);
                if ($value) {
                    $colors[$key] = $value;
                }
            }
        }

        return $colors;
    }

    public static function getRefreshInterval()
    {
        $interval = (int)\Option::get(self::OPTION_REFRESH_INTERVAL, self::DEFAULT_REFRESH_INTERVAL);

        return in_array($interval, self::$refresh_intervals) ? $interval : self::DEFAULT_REFRESH_INTERVAL;
    }

    /**
     * Returns the colour in "#rrggbb" form or null if it is not valid.
     */
    public static function sanitizeColor($value)
    {
        if (!is_string($value) || !preg_match('/^#[0-9a-fA-F]{6}$/', trim($value))) {
            return null;
        }

        return strtolower(trim($value));
    }

    /**
     * <style> with the colours chosen in the settings (empty if all colours are default).
     */
    public static function colorsStyle()
    {
        $colors = self::getColors();
        if ($colors == self::$default_colors) {
            return '';
        }

        $css = '';
        foreach (['light' => 'html:not(.dm)', 'dark' => 'html.dm'] as $theme => $prefix) {
            $vars = [];
            $rows = [];
            foreach (['active', 'busy', 'reply'] as $kind) {
                $bg = $colors[$theme.'_'.$kind.'_bg'];
                if ($bg != self::$default_colors[$theme.'_'.$kind.'_bg']) {
                    $vars[] = '--chl-'.$kind.'-bg:'.$bg;
                    // Hover: a bit darker on a light background, a bit lighter on a dark one.
                    $vars[] = '--chl-'.$kind.'-hover:'.self::mixColor($bg, self::isLight($bg) ? '#000000' : '#ffffff', 0.07);
                    // Readable text on the chosen background.
                    $rows[$kind] = self::textVars($bg);
                }
                if ($kind == 'active') {
                    $bar = $colors[$theme.'_active_bar'];
                    if ($bar != self::$default_colors[$theme.'_active_bar']) {
                        $vars[] = '--chl-active-bar:'.$bar;
                    }
                } else {
                    $accent = $colors[$theme.'_'.$kind.'_accent'];
                    if ($accent != self::$default_colors[$theme.'_'.$kind.'_accent']) {
                        $vars[] = '--chl-'.$kind.'-accent:'.$accent;
                        $vars[] = '--chl-'.$kind.'-pill-text:'.(self::isLight($accent) ? '#1f1f1f' : '#ffffff');
                    }
                }
            }
            if ($vars) {
                $css .= $prefix.' .table-conversations{'.implode(';', $vars).'}';
            }
            $row_selectors = [
                'active' => 'tr.conv-row.conv-active:not(.chl-busy)',
                'busy'   => 'tr.chl-busy:not(.chl-replying)',
                'reply'  => 'tr.chl-busy.chl-replying',
            ];
            foreach ($rows as $kind => $text_vars) {
                $css .= $prefix.' .table-conversations tbody '.$row_selectors[$kind].'{'.$text_vars.'}';
                // "body" makes it stronger than the default text colour in module.css.
                $css .= $prefix.' body .table-conversations tbody '.$row_selectors[$kind].' .conv-customer-name,'
                    .$prefix.' body .table-conversations tbody '.$row_selectors[$kind].' td.conv-subject p:first-of-type{color:var(--fs-text)}';
            }
        }
        if (!$css) {
            return '';
        }

        return '<style id="convhighlight-colors">'.$css.'</style>'."\n";
    }

    /**
     * Text colour variables which are readable on the given background.
     */
    protected static function textVars($bg)
    {
        if (self::isLight($bg)) {
            return '--fs-text:#111827;--fs-text-soft:#1f2937;--fs-text-muted:#4b5563';
        } else {
            return '--fs-text:#f9fafb;--fs-text-soft:#e5e7eb;--fs-text-muted:#c0c6d0';
        }
    }

    protected static function rgb($color)
    {
        return [hexdec(substr($color, 1, 2)), hexdec(substr($color, 3, 2)), hexdec(substr($color, 5, 2))];
    }

    /**
     * Relative luminance (WCAG) is above the middle: dark text reads better.
     */
    public static function isLight($color)
    {
        $l = [];
        foreach (self::rgb($color) as $c) {
            $c = $c / 255;
            $l[] = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
        }
        $luminance = 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];

        // Contrast with black is higher than with white.
        return ($luminance + 0.05) / 0.05 > 1.05 / ($luminance + 0.05);
    }

    public static function mixColor($color, $with, $amount)
    {
        $a = self::rgb($color);
        $b = self::rgb($with);
        $result = '#';
        for ($i = 0; $i < 3; $i++) {
            $result .= sprintf('%02x', (int)round($a[$i] * (1 - $amount) + $b[$i] * $amount));
        }

        return $result;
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

{{-- ConvHighlight: Manage → Settings → Highlighting. The behaviour is in Public/js/module.js. --}}
@php
    $chl_name = \Modules\ConvHighlight\Providers\ConvHighlightServiceProvider::OPTION_COLORS;
    $chl_colors = $settings[$chl_name];
    $chl_themes = [
        'light' => __('Light theme'),
        'dark'  => __('Dark theme'),
    ];
    $chl_groups = [
        'active' => [__('New conversations'),   ['bg' => __('Background'), 'bar' => __('Bar')]],
        'busy'   => [__('Someone is viewing'),  ['bg' => __('Background'), 'accent' => __('Bar and label')]],
        'reply'  => [__('Someone is replying'), ['bg' => __('Background'), 'accent' => __('Bar and label')]],
    ];
@endphp
<form class="form-horizontal margin-top" method="POST" action="" id="chl-settings">
    {{ csrf_field() }}

    <div class="form-group">
        <div class="col-sm-offset-2 col-sm-8">
            <p class="help-block">
                {{ __('Conversations list settings. Changes are visible to all users after the page is refreshed.') }}
            </p>
        </div>
    </div>

    @php
        $chl_refresh = \Modules\ConvHighlight\Providers\ConvHighlightServiceProvider::OPTION_AUTO_REFRESH;
        $chl_interval = \Modules\ConvHighlight\Providers\ConvHighlightServiceProvider::OPTION_REFRESH_INTERVAL;
    @endphp
    <h3 class="subheader">{{ __('Conversations list') }}</h3>

    <div class="form-group">
        <label for="chl_auto_refresh" class="col-sm-2 control-label">{{ __('Refresh automatically') }}</label>
        <div class="col-sm-8">
            <div class="controls">
                <div class="onoffswitch-wrap">
                    <div class="onoffswitch">
                        <input type="checkbox" name="settings[{{ $chl_refresh }}]" value="1" id="chl_auto_refresh" class="onoffswitch-checkbox" @if (old('settings.'.$chl_refresh, $settings[$chl_refresh]))checked="checked"@endif>
                        <label class="onoffswitch-label" for="chl_auto_refresh"></label>
                    </div>
                </div>
            </div>
            <p class="help-block">
                {{ __('Lists (Unassigned, Mine, Assigned...) update themselves without reloading the page: new and closed conversations, assignments, status changes made by other users. The list is not refreshed while conversations are selected or the browser tab is in the background.') }}
            </p>
            <div class="controls form-inline">
                <label for="chl_refresh_interval" class="control-label">{{ __('Check every') }}</label>
                <select id="chl_refresh_interval" class="form-control input-sm" name="settings[{{ $chl_interval }}]">
                    @foreach ($refresh_intervals as $seconds)
                        <option value="{{ $seconds }}" @if ((int)old('settings.'.$chl_interval, $settings[$chl_interval]) == $seconds)selected="selected"@endif>{{ __(':count s', ['count' => $seconds]) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    @foreach ($chl_themes as $theme => $theme_title)
        <h3 class="subheader">{{ $theme_title }}</h3>

        @foreach ($chl_groups as $kind => $group)
            <div class="form-group">
                <label class="col-sm-2 control-label">{{ $group[0] }}</label>
                <div class="col-sm-8">
                    <div class="chl-color-fields">
                        @foreach ($group[1] as $part => $part_title)
                            @php $key = $theme.'_'.$kind.'_'.$part; @endphp
                            <label class="chl-color-field">
                                <input type="color"
                                    name="settings[{{ $chl_name }}][{{ $key }}]"
                                    value="{{ old('settings.'.$chl_name.'.'.$key, $chl_colors[$key]) }}"
                                    data-default="{{ $default_colors[$key] }}"
                                    data-key="{{ $key }}">
                                <span>{{ $part_title }}</span>
                            </label>
                        @endforeach
                    </div>
                    @foreach ($group[1] as $part => $part_title)
                        @include('partials/field_error', ['field' => 'settings.'.$chl_name.'.'.$theme.'_'.$kind.'_'.$part])
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="form-group">
            <label class="col-sm-2 control-label">{{ __('Preview') }}</label>
            <div class="col-sm-8">
                <div class="chl-preview chl-preview-{{ $theme }}" data-theme="{{ $theme }}">
                    <div class="chl-preview-row chl-preview-plain">
                        <span class="chl-preview-subject">{{ __('Conversation subject') }}</span>
                    </div>
                    <div class="chl-preview-row chl-preview-active">
                        <span class="chl-preview-subject">{{ __('New conversation') }}</span>
                    </div>
                    <div class="chl-preview-row chl-preview-busy">
                        <span class="chl-preview-pill">● {{ __(':user is viewing', ['user' => 'Anna']) }}</span>
                        <span class="chl-preview-subject">{{ __('Conversation subject') }}</span>
                    </div>
                    <div class="chl-preview-row chl-preview-reply">
                        <span class="chl-preview-pill">✎ {{ __(':user is replying', ['user' => 'Jan']) }}</span>
                        <span class="chl-preview-subject">{{ __('Conversation subject') }}</span>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="form-group margin-top">
        <div class="col-sm-6 col-sm-offset-2">
            <button type="submit" class="btn btn-primary">
                {{ __('Save') }}
            </button>
            <button type="button" class="btn btn-link" id="chl-reset">
                {{ __('Restore defaults') }}
            </button>
        </div>
    </div>
</form>

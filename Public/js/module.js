/**
 * ConvHighlight: updates highlighting of conversations in the list in real time,
 * when other users open a conversation, start / finish replying or leave it.
 * The initial state is rendered on the server (Providers/ConvHighlightServiceProvider.php).
 *
 * Realtime events make changes appear fast, and the list also asks the server for the
 * current state every few seconds (sync), so highlights whose "finished viewing" event
 * was late or lost do not stay on the screen.
 */
$(document).ready(function() {
	// How often the list asks the server for the current viewers (ms).
	var SYNC_INTERVAL = 10000;
	// Viewers added by a realtime event are kept this long even if the server does not list them yet (ms).
	var EVENT_GRACE = 20000;

	// On a conversation page: tell the server immediately when the user leaves the page,
	// so that other users stop seeing the conversation as busy right away (not after ~1 minute).
	var conversation_id = parseInt(getGlobalAttr('conversation_id'));
	if (conversation_id && navigator.sendBeacon && typeof(FormData) != "undefined") {
		var left = false;
		var leave = function() {
			if (left) {
				return;
			}
			left = true;
			var form = new FormData();
			form.append('_token', getCsrfToken());
			form.append('conversation_id', conversation_id);
			navigator.sendBeacon(Vars.public_url+'/convhighlight/leave', form);
		};
		window.addEventListener('pagehide', leave);
		// bfcache: the page was restored from the history, the user is viewing it again.
		window.addEventListener('pageshow', function(e) {
			if (e.persisted) {
				left = false;
			}
		});
	}

	function getRow(conversation_id)
	{
		return $('.table-conversations tr[data-conversation_id="'+parseInt(conversation_id)+'"]');
	}

	// Event data comes HTML-encoded (see App\Events\RealtimeConvView::dispatchSelf()).
	function decodeEntities(text)
	{
		return $('<textarea/>').html(text || '').text();
	}

	// Must stay in sync with viewerHtml() in the service provider.
	// name must be plain text (already decoded).
	function viewerElement(user_id, name, replying)
	{
		var text;
		if (replying) {
			text = Lang.get("messages.user_replying", {'user': name});
		} else {
			text = Lang.get("messages.user_viewing", {'user': name});
		}
		return $('<span/>')
			.addClass('chl-viewer'+(replying ? ' chl-viewer-replying' : ''))
			.attr('data-user-id', parseInt(user_id))
			.attr('data-replying', replying ? '1' : '0')
			.text(text);
	}

	function getPill(row)
	{
		var pill = row.find('.chl-pill:first');
		if (!pill.length) {
			pill = $('<span class="chl-pill"></span>');
			row.find('td.conv-subject p:first').prepend(pill);
		}
		return pill;
	}

	// Extra rows which modules print right after the conversation row
	// (e.g. Custom Fields values): they get the same highlight as the row.
	function getExtraRows(row)
	{
		return row.nextUntil('tr[data-conversation_id]').filter('tr');
	}

	// Recalculate row classes from the label contents.
	function refreshRow(row)
	{
		var pill = getPill(row);
		var viewers = pill.children('.chl-viewer');
		// Replying users go first.
		pill.append(viewers.filter('[data-replying="0"]'));
		var busy = viewers.length > 0;
		var replying = viewers.filter('[data-replying="1"]').length > 0;
		row.toggleClass('chl-busy', busy);
		row.toggleClass('chl-replying', replying);
		getExtraRows(row)
			.addClass('chl-extra')
			.toggleClass('chl-busy', busy)
			.toggleClass('chl-replying', replying);
		if (!busy) {
			// Hide the core tiny corner badge too, as it is not updated in real time.
			row.find('.viewer-badge').remove();
		}
	}

	function refreshAllRows()
	{
		$('.table-conversations tr[data-conversation_id]').each(function() {
			refreshRow($(this));
		});
	}

	// Initial state rendered on the server: highlight the extra rows too.
	refreshAllRows();

	// The list is reloaded via ajax (pagination, folders, bulk actions...).
	var refresh_timer = null;
	$(document).ajaxComplete(function() {
		clearTimeout(refresh_timer);
		refresh_timer = setTimeout(refreshAllRows, 50);
	});

	// ---------- Sync with the server ----------

	var sync_running = false;
	var last_sync = 0;

	function sync()
	{
		if (sync_running || document.hidden) {
			return;
		}
		var ids = [];
		$('.table-conversations tr[data-conversation_id]').each(function() {
			var id = parseInt($(this).attr('data-conversation_id'));
			if (id) {
				ids.push(id);
			}
		});
		if (!ids.length) {
			return;
		}
		sync_running = true;
		last_sync = Date.now();
		$.ajax({
			url: Vars.public_url+'/convhighlight/viewers',
			type: 'GET',
			data: {ids: ids.join(',')},
			dataType: 'json',
			cache: false,
			global: false, // Do not trigger ajaxComplete / FreeScout loaders.
			success: function(response) {
				if (!response || typeof(response) != 'object') {
					return;
				}
				$.each(response, function(id, viewers) {
					var row = getRow(id);
					if (!row.length || !$.isArray(viewers)) {
						return;
					}
					var pill = getPill(row);
					var list = $.map(viewers, function(v) {
						return {user_id: parseInt(v.user_id), name: v.name, replying: !!v.replying};
					});
					// Keep viewers which have just arrived via a realtime event:
					// the server may not have saved them yet.
					var now = Date.now();
					pill.children('.chl-viewer[data-added]').each(function() {
						var el = $(this);
						var user_id = parseInt(el.attr('data-user-id'));
						if (now - parseInt(el.attr('data-added')) > EVENT_GRACE) {
							return;
						}
						for (var i = 0; i < list.length; i++) {
							if (list[i].user_id == user_id) {
								return;
							}
						}
						list.push({user_id: user_id, element: el.clone(), replying: el.attr('data-replying') == '1'});
					});
					// Skip rebuilding when nothing changed (avoids flicker).
					var current = pill.children('.chl-viewer').map(function() {
						return $(this).attr('data-user-id')+':'+$(this).attr('data-replying');
					}).get().join(',');
					var fresh = $.map(list, function(v) {
						return v.user_id+':'+(v.replying ? '1' : '0');
					}).join(',');
					if (current != fresh) {
						pill.empty();
						$.each(list, function(i, v) {
							pill.append(v.element || viewerElement(v.user_id, v.name, v.replying));
						});
					}
					refreshRow(row);
				});
			},
			complete: function() {
				sync_running = false;
			}
		});
	}

	// sync() does nothing on pages without the conversations list.
	setInterval(sync, SYNC_INTERVAL);
	document.addEventListener('visibilitychange', function() {
		// Back to the tab: show the current state right away.
		if (!document.hidden && Date.now() - last_sync > 2000) {
			sync();
		}
	});

	// ---------- Realtime events ----------

	if (typeof(poly) == "undefined" || !poly || typeof(poly.subscribe) != "function") {
		return;
	}

	var channel = poly.subscribe('conv');

	// User opened the conversation or started / finished replying.
	channel.on('App\\Events\\RealtimeConvView', function(data, event) {
		if (!data || !data.conversation_id || data.user_id == getGlobalAttr('auth_user_id')) {
			return;
		}
		var row = getRow(data.conversation_id);
		if (!row.length) {
			return;
		}
		var pill = getPill(row);
		pill.children('.chl-viewer[data-user-id="'+parseInt(data.user_id)+'"]').remove();
		pill.append(
			viewerElement(data.user_id, decodeEntities(data.user_name), parseInt(data.replying))
				.attr('data-added', Date.now())
		);
		refreshRow(row);
	});

	// User left the conversation.
	channel.on('App\\Events\\RealtimeConvViewFinish', function(data, event) {
		if (!data || !data.conversation_id || data.user_id == getGlobalAttr('auth_user_id')) {
			return;
		}
		var row = getRow(data.conversation_id);
		if (!row.length) {
			return;
		}
		getPill(row).children('.chl-viewer[data-user-id="'+parseInt(data.user_id)+'"]').remove();
		refreshRow(row);
	});
});

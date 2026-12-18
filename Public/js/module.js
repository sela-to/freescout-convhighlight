/**
 * ConvHighlight: updates highlighting of conversations in the list in real time,
 * when other users open a conversation, start / finish replying or leave it.
 * The initial state is rendered on the server (Providers/ConvHighlightServiceProvider.php).
 */
$(document).ready(function() {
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

	if (typeof(poly) == "undefined" || !poly || typeof(poly.subscribe) != "function") {
		return;
	}

	function getRow(conversation_id)
	{
		return $('.table-conversations tr.conv-row[data-conversation_id="'+parseInt(conversation_id)+'"]');
	}

	// Event data comes HTML-encoded (see App\Events\RealtimeConvView::dispatchSelf()).
	function decodeEntities(text)
	{
		return $('<textarea/>').html(text || '').text();
	}

	// Must stay in sync with viewerHtml() in the service provider.
	function viewerElement(user_id, user_name, replying)
	{
		var name = decodeEntities(user_name);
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

	// Recalculate row classes from the label contents.
	function refreshRow(row)
	{
		var pill = getPill(row);
		var viewers = pill.children('.chl-viewer');
		// Replying users go first.
		pill.append(viewers.filter('[data-replying="0"]'));
		row.toggleClass('chl-busy', viewers.length > 0);
		row.toggleClass('chl-replying', viewers.filter('[data-replying="1"]').length > 0);
		if (!viewers.length) {
			// Hide the core tiny corner badge too, as it is not updated in real time.
			row.find('.viewer-badge').remove();
		}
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
		pill.append(viewerElement(data.user_id, data.user_name, parseInt(data.replying)));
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

/**
 * Office Automation - Admin Bar Notifications
 * Keeps the unread badge in sync while the page stays open.
 */
(function ($) {
    'use strict';

    var POLL_MS = 60000;

    $(function () {
        var $bar = $('#wp-admin-bar-persian-oa-notifications');
        if (!$bar.length || typeof persianOaAdminBar === 'undefined') {
            return;
        }

        $bar.on('mouseenter', function () {
            $(this).addClass('persian-oa-ab-open');
        }).on('mouseleave', function () {
            $(this).removeClass('persian-oa-ab-open');
        });

        function renderBadge(count) {
            var $title = $bar.children('.ab-item');
            var $badge = $title.find('.persian-oa-ab-badge');
            if (count > 0) {
                if (!$badge.length) {
                    $badge = $('<span class="persian-oa-ab-badge"></span>');
                    $title.find('.persian-oa-ab-icon').after($badge);
                }
                $badge.text(Math.min(count, 99));
            } else {
                $badge.remove();
            }
        }

        var lastCount = null;

        function notifyDesktop(count) {
            if (!persianOaAdminBar.desktop || !window.Notification || Notification.permission !== 'granted') {
                return;
            }
            if (lastCount !== null && count > lastCount) {
                var notice = new Notification('اتوماسیون اداری', { body: 'اعلان جدیدی دارید.' });
                notice.onclick = function () {
                    window.focus();
                };
            }
        }

        function poll() {
            if (document.hidden) {
                return;
            }
            $.post(persianOaAdminBar.ajaxUrl, { action: 'persian_oa_get_unread_count', nonce: persianOaAdminBar.nonce }, function (response) {
                if (response && response.success) {
                    var count = parseInt(response.data.notifications_count, 10) || 0;
                    notifyDesktop(count);
                    lastCount = count;
                    renderBadge(count);
                }
            });
        }

        setInterval(poll, POLL_MS);
    });
})(jQuery);

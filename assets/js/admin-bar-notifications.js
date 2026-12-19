/**
 * Office Automation - Admin Bar Notifications
 * Keeps the unread badge and dropdown list in sync while the page stays open.
 */
(function ($) {
    'use strict';

    var POLL_MS = 60000;

    $(function () {
        var $bar = $('#wp-admin-bar-persian-oa-notifications');
        if (!$bar.length || typeof persianOaAdminBar === 'undefined') {
            return;
        }

        var $submenu = $bar.find('#wp-admin-bar-persian-oa-notifications-default');
        var lastCount = parseInt(persianOaAdminBar.initialCount, 10);
        if (isNaN(lastCount)) {
            lastCount = parseInt($bar.children('.ab-item').find('.persian-oa-ab-badge').text(), 10) || 0;
        }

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

        function renderDropdown(notifications, count) {
            if (!$submenu.length) {
                return;
            }

            var $viewAll = $submenu.children('#wp-admin-bar-persian-oa-notifications-view-all');
            var $markAll = $submenu.children('#wp-admin-bar-persian-oa-notifications-mark-all');

            $submenu.children('.persian-oa-ab-notification-item, .persian-oa-ab-empty').remove();

            var items = Array.isArray(notifications) ? notifications : [];
            if (count === 0 || items.length === 0) {
                var $emptyLi = $('<li id="wp-admin-bar-persian-oa-notifications-empty" role="group" class="persian-oa-ab-empty"></li>');
                var $emptyDiv = $('<div class="ab-item ab-empty-item" role="menuitem"></div>');
                $emptyDiv.append($('<span class="persian-oa-ab-notice persian-oa-ab-notice--empty"></span>').text('اعلان جدیدی ندارید'));
                $emptyLi.append($emptyDiv);
                if ($viewAll.length) {
                    $viewAll.before($emptyLi);
                } else {
                    $submenu.prepend($emptyLi);
                }
                $markAll.remove();
                return;
            }

            var fragment = document.createDocumentFragment();
            items.forEach(function (n) {
                var id = parseInt(n.id, 10) || 0;
                var $li = $('<li></li>', {
                    id: 'wp-admin-bar-persian-oa-notification-' + id,
                    role: 'group',
                    'class': 'persian-oa-ab-notification-item'
                });
                var $a = $('<a></a>', {
                    'class': 'ab-item',
                    role: 'menuitem',
                    href: n.open_url || persianOaAdminBar.viewAllUrl || '#',
                    title: n.plain_message || ''
                });
                $a.append($('<span class="persian-oa-ab-notification-title"></span>').text(n.title || ''));
                $a.append($('<span class="persian-oa-ab-notification-meta"></span>').text(n.time_ago || ''));
                $a.append($('<span class="persian-oa-ab-notification-preview"></span>').text(n.preview || ''));
                $li.append($a);
                fragment.appendChild($li[0]);
            });

            if ($viewAll.length) {
                $viewAll.before(fragment);
            } else {
                $submenu.prepend(fragment);
            }

            if (!$markAll.length && persianOaAdminBar.markAllUrl) {
                var $newMarkAll = $('<li id="wp-admin-bar-persian-oa-notifications-mark-all" role="group" class="persian-oa-ab-footer"></li>');
                var $markLink = $('<a></a>', {
                    'class': 'ab-item',
                    role: 'menuitem',
                    href: persianOaAdminBar.markAllUrl
                });
                $markLink.append($('<span class="persian-oa-ab-footer-link persian-oa-ab-mark-all"></span>').text('✓ همه را خواندم'));
                $newMarkAll.append($markLink);
                $submenu.append($newMarkAll);
            }
        }

        function notifyDesktop(count) {
            if (!persianOaAdminBar.desktop || !window.Notification || Notification.permission !== 'granted') {
                return;
            }
            if (count > lastCount) {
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
            $.post(
                persianOaAdminBar.ajaxUrl,
                { action: 'persian_oa_get_notifications', nonce: persianOaAdminBar.nonce },
                function (response) {
                    if (response && response.success && response.data) {
                        var count = parseInt(response.data.count, 10) || 0;
                        notifyDesktop(count);
                        lastCount = count;
                        renderBadge(count);
                        renderDropdown(response.data.notifications, count);
                    }
                }
            );
        }

        $bar.on('click', '#wp-admin-bar-persian-oa-notifications-mark-all > a', function (e) {
            e.preventDefault();
            var $link = $(this);
            if ($link.data('busy')) {
                return;
            }
            $link.data('busy', true);
            $.post(
                persianOaAdminBar.ajaxUrl,
                {
                    action: 'persian_oa_mark_all_notifications_read',
                    nonce: persianOaAdminBar.nonce,
                    ajax: 1
                },
                function (response) {
                    if (response && response.success) {
                        lastCount = 0;
                        renderBadge(0);
                        renderDropdown([], 0);
                        $('#toplevel_page_office-automation .awaiting-mod').remove();
                        $('.persian-oa-notification-unread').removeClass('persian-oa-notification-unread');
                    }
                }
            ).always(function () {
                $link.data('busy', false);
            });
        });

        setInterval(poll, POLL_MS);
    });
})(jQuery);

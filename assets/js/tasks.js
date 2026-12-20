/**
 * Task Management JavaScript
 * Features: Persistent Timer, Linked Status Actions, Checklist, Comments
 */
jQuery(document).ready(function($) {
    // --- Configuration & Init ---
    if (typeof oaTaskData === 'undefined') {
        // Only run logic if oaTaskData is present (Task View/Edit)
        // Or if we are on list/create page which might not have oaTaskData fully populated or different
        // But we moved general logic here too.
        
        // If not on task view/edit, just run general handlers if elements exist
        
        // Recurring Checkbox
        $('#persian-oa-recurring-check').change(function() {
            if($(this).is(':checked')) {
                $('#persian-oa-recurring-pattern').slideDown();
            } else {
                $('#persian-oa-recurring-pattern').slideUp();
            }
        });

        // Search
        $('#persian-oa-task-search-list').on('keyup', function() {
            var value = $(this).val().toLowerCase();
            $('.persian-oa-task-item').filter(function() {
                var text = $(this).find('.persian-oa-task-title').text().toLowerCase();
                $(this).toggle(text.indexOf(value) > -1);
            });
        });

        // Datepickers for create/edit
        if (typeof SimplePersianDatePicker !== 'undefined') {
            if (document.getElementById('deadline-jalali')) {
                new SimplePersianDatePicker(
                    document.getElementById('deadline-jalali'),
                    document.getElementById('deadline-gregorian'),
                    { defaultToday: false }
                );
            }
            if (document.getElementById('start-date-jalali')) {
                new SimplePersianDatePicker(
                    document.getElementById('start-date-jalali'),
                    document.getElementById('start-date-gregorian'),
                    { defaultToday: false }
                );
            }
        }

        return; 
    }

    const taskId = oaTaskData.id;
    const taskStatus = oaTaskData.status;
    const nonce = oaTaskData.nonce;
    const ajaxUrl = oaTaskData.ajaxUrl || window.ajaxurl;

    // Initialize Persian Date Pickers if present
    if (typeof SimplePersianDatePicker !== 'undefined') {
        // Create Task Page
        if (document.getElementById('deadline-jalali')) {
            new SimplePersianDatePicker(
                document.getElementById('deadline-jalali'),
                document.getElementById('deadline-gregorian'),
                { defaultToday: false }
            );
        }
        if (document.getElementById('start-date-jalali')) {
            new SimplePersianDatePicker(
                document.getElementById('start-date-jalali'),
                document.getElementById('start-date-gregorian'),
                { defaultToday: false }
            );
        }
    }

    // Recurring Checkbox Logic
    $('#persian-oa-recurring-check').change(function() {
        if($(this).is(':checked')) {
            $('#persian-oa-recurring-pattern').slideDown();
        } else {
            $('#persian-oa-recurring-pattern').slideUp();
        }
    });

    const STORAGE_KEY = `persian_oa_timer_start_${taskId}`;
    let timerInterval;

    // Initialize
    initTimer();

    // --- Timer Logic (Persistent) ---
    
    function initTimer() {
        // Check if task is completed, if so, clear any running timer
        if (taskStatus === 'completed') {
            localStorage.removeItem(STORAGE_KEY);
            return;
        }

        const storedStart = localStorage.getItem(STORAGE_KEY);
        if (storedStart) {
            // Resume timer
            runTimerDisplay(parseInt(storedStart));
            showStopButton();
        }
    }

    function startTimer() {
        const startTime = Date.now();
        localStorage.setItem(STORAGE_KEY, startTime);
        runTimerDisplay(startTime);
        showStopButton();
    }

    function stopTimer() {
        const storedStart = localStorage.getItem(STORAGE_KEY);
        if (!storedStart) return 0;

        clearInterval(timerInterval);
        localStorage.removeItem(STORAGE_KEY);
        
        showPlayButton();
        $('#persian-oa-timer-display').text("00:00:00");
        $('.persian-oa-timer-widget').css('border-color', 'var(--persian-oa-gray-200)');

        // Calculate duration in seconds
        const endTime = Date.now();
        return Math.floor((endTime - parseInt(storedStart)) / 1000);
    }

    function runTimerDisplay(startTime) {
        // Clear existing to avoid duplicates
        if (timerInterval) clearInterval(timerInterval);

        showStopButton(); // Ensure UI is correct
        
        // Update immediately
        updateDisplay();

        timerInterval = setInterval(updateDisplay, 1000);

        function updateDisplay() {
            const now = Date.now();
            const diff = Math.floor((now - startTime) / 1000);
            
            // Format HH:MM:SS
            const date = new Date(0);
            date.setSeconds(diff);
            const timeString = date.toISOString().substr(11, 8);
            $('#persian-oa-timer-display').text(timeString);
        }
    }

    function showStopButton() {
        $('#persian-oa-btn-start-timer').hide();
        $('#persian-oa-btn-stop-timer').show();
        $('.persian-oa-timer-widget').css('border-color', 'var(--persian-oa-success)');
    }

    function showPlayButton() {
        $('#persian-oa-btn-stop-timer').hide();
        $('#persian-oa-btn-start-timer').show();
    }

    // --- UI Event Handlers ---

    // 1. Timer Buttons
    $('#persian-oa-btn-start-timer').click(function() {
        startTimer();
    });

    $('#persian-oa-btn-stop-timer').click(function() {
        const durationSeconds = stopTimer();
        openManualTimeModal(durationSeconds);
    });

    // 2. Status Buttons (Linked to Timer)
    $('.persian-oa-status-btn').click(function(e) {
        e.preventDefault();
        const newStatus = $(this).data('status');
        
        if(!confirm('آیا مطمئن هستید؟')) return;

        updateStatus(newStatus, function() {
            // Intelligent Linking (only after server accepts status change)
            if (newStatus === 'in_progress') {
                if (!localStorage.getItem(STORAGE_KEY)) {
                    startTimer();
                }
            } else if (newStatus === 'completed') {
                if (localStorage.getItem(STORAGE_KEY)) {
                    stopTimer();
                }
            }
        });
    });

    // 3. Status Select
    const $statusSelect = $('#persian-oa-status-select');
    let prevStatusVal = $statusSelect.val();
    $statusSelect.on('focus', function() {
        prevStatusVal = $(this).val();
    }).change(function() {
        const newStatus = $(this).val();
        if(!confirm('آیا از تغییر وضعیت اطمینان دارید؟')) {
            $(this).val(prevStatusVal);
            return;
        }
        updateStatus(newStatus, null, function() {
            $statusSelect.val(prevStatusVal);
        });
    });

    // --- Core Actions ---

    function updateStatus(status, onSuccess, onError) {
        $.post(ajaxUrl, {
            action: 'persian_oa_task_update_status',
            task_id: taskId,
            status: status,
            nonce: nonce
        }, function(res) {
            if(res.success) {
                if (typeof onSuccess === 'function') onSuccess();
                location.reload();
            } else {
                alert((res.data && res.data.message) || res.message || 'خطا در تغییر وضعیت');
                if (typeof onError === 'function') onError();
            }
        }).fail(function() {
            alert('خطا در ارتباط با سرور');
            if (typeof onError === 'function') onError();
        });
    }

    let timeDatePicker = null;

    function openManualTimeModal(durationSeconds = 0) {
        const now = new Date();
        const effectiveSeconds = durationSeconds > 0 ? Math.max(60, durationSeconds) : 0;
        const start = new Date(now.getTime() - effectiveSeconds * 1000);
        const startIso = toLocalISOString(start);
        const endIso = toLocalISOString(now);

        $('#persian-oa-time-date').val(startIso.slice(0, 10));
        $('#persian-oa-time-start').val(startIso.slice(11, 16));
        $('#persian-oa-time-end').val(startIso.slice(0, 10) === endIso.slice(0, 10) ? endIso.slice(11, 16) : '23:59');

        if (!timeDatePicker && typeof SimplePersianDatePicker !== 'undefined' && document.getElementById('persian-oa-time-date-jalali')) {
            timeDatePicker = new SimplePersianDatePicker(
                document.getElementById('persian-oa-time-date-jalali'),
                document.getElementById('persian-oa-time-date'),
                { defaultToday: true }
            );
        }
        $('#persian-oa-manual-time-modal').fadeIn();
    }

    $('#persian-oa-open-manual-time-btn').on('click', function(e) {
        e.preventDefault();
        openManualTimeModal(0);
    });

    // --- Helper: Date Formatting ---
    function toLocalISOString(date) {
        const offset = date.getTimezoneOffset() * 60000;
        const localISOTime = (new Date(date.getTime() - offset)).toISOString().slice(0, -1);
        return localISOTime;
    }

    // --- Other Modules (Checklist, Comments, Description, etc.) ---
    
    // Tabs
    $('.persian-oa-tab-btn').click(function(e) {
        e.preventDefault();
        $('.persian-oa-tab-btn').removeClass('active');
        $(this).addClass('active');
        $('.persian-oa-tab-content').removeClass('active');
        $('#tab-' + $(this).data('tab')).addClass('active');
    });

    // Description Editing
    $('#persian-oa-edit-desc-btn').click(function() {
        $('#persian-oa-desc-content').hide();
        $('#persian-oa-desc-edit-container').fadeIn();
        $(this).hide();
    });

    $('#persian-oa-cancel-desc-btn').click(function() {
        $('#persian-oa-desc-edit-container').hide();
        $('#persian-oa-desc-content').fadeIn();
        $('#persian-oa-edit-desc-btn').show();
    });

    $('#persian-oa-save-desc-btn').click(function() {
        const newDesc = $('#persian-oa-desc-edit-area').val();
        const $btn = $(this);
        $btn.prop('disabled', true).text('در حال ذخیره...');

        $.post(ajaxUrl, {
            action: 'persian_oa_task_update_description',
            task_id: taskId,
            description: newDesc,
            nonce: nonce
        }, function(res) {
            if(res.success) location.reload();
            else {
                alert((res.data && res.data.message) || res.message || 'خطا');
                $btn.prop('disabled', false).text('ذخیره');
            }
        }).fail(function() {
            alert('خطا در ارتباط با سرور');
            $btn.prop('disabled', false).text('ذخیره');
        });
    });

    // Delete Task
    $('.persian-oa-delete-btn').click(function(e) {
        e.preventDefault();
        if(!confirm('هشدار: حذف غیرقابل بازگشت است.')) return;
        
        $.post(ajaxUrl, {
            action: 'persian_oa_task_delete',
            task_id: taskId,
            nonce: nonce
        }, function(res) {
            if(res.success) window.location.href = oaTaskData.tasksListUrl || 'admin.php?page=persian-oa-tasks';
            else alert((res.data && res.data.message) || res.message || 'خطا در حذف وظیفه');
        }).fail(function() {
            alert('خطا در ارتباط با سرور');
        });
    });

    // Checklist Logic
    $(document).on('change', '.persian-oa-checklist-cb', function() {
        const isChecked = $(this).is(':checked');
        $(this).siblings('.persian-oa-text').toggleClass('completed', isChecked);
        updateChecklistProgress();
        saveChecklist();
    });

    $('#persian-oa-add-check-btn').click(addChecklistItem);
    $('#persian-oa-new-checklist-text').keypress(function(e) {
        if(e.which === 13) addChecklistItem();
    });

    $(document).on('click', '.persian-oa-checklist-delete', function() {
        $(this).closest('li').remove();
        updateChecklistProgress();
        saveChecklist();
    });

    function addChecklistItem() {
        const text = $('#persian-oa-new-checklist-text').val().trim();
        if(!text) return;
        
        const html = `
            <li class="persian-oa-checklist-row" style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                <label class="persian-oa-checkbox-container" style="flex:1;margin:0;">
                    <input type="checkbox" class="persian-oa-checklist-cb">
                    <span class="persian-oa-checkmark"></span>
                    <span class="persian-oa-text">${$('<div>').text(text).html()}</span>
                </label>
                <button type="button" class="persian-oa-checklist-delete" title="حذف مورد" style="background:none;border:none;color:#94a3b8;cursor:pointer;font-size:16px;padding:2px 6px;">×</button>
            </li>`;
            
        $('#persian-oa-checklist-items').append(html);
        $('#persian-oa-new-checklist-text').val('');
        updateChecklistProgress();
        saveChecklist();
    }
    
    function updateChecklistProgress() {
        const total = $('.persian-oa-checklist-cb').length;
        const checked = $('.persian-oa-checklist-cb:checked').length;
        $('.persian-oa-badge-counter').text(`${checked} / ${total}`);
    }

    function saveChecklist() {
        const items = [];
        $('#persian-oa-checklist-items li').each(function() {
            items.push({
                text: $(this).find('.persian-oa-text').text().trim(),
                checked: $(this).find('input').is(':checked')
            });
        });

        $.post(ajaxUrl, {
            action: 'persian_oa_task_update_checklist',
            task_id: taskId,
            checklist: JSON.stringify(items),
            nonce: nonce
        }, function(res) {
            if (res && res.success) {
                const progress = (res.data && typeof res.data.progress !== 'undefined') ? res.data.progress : res.progress;
                if (typeof progress !== 'undefined') {
                    $('.persian-oa-progress-value').css('width', progress + '%');
                    $('.persian-oa-progress-bar-fill').css('width', progress + '%');
                }
            } else {
                alert((res && res.data && res.data.message) || (res && res.message) || 'خطا در ذخیره چک‌لیست');
            }
        }).fail(function() {
            alert('خطا در ارتباط با سرور هنگام ذخیره چک‌لیست');
        });
    }

    // Manual Time Log Submit
    $('#persian-oa-submit-time-manual').click(function() {
        const $btn = $(this);
        const date = $('#persian-oa-time-date').val();
        const start = $('#persian-oa-time-start').val();
        const end = $('#persian-oa-time-end').val();
        const desc = $('#persian-oa-time-desc').val();
        
        if (!date || !start || !end) return alert('تاریخ و ساعت شروع و پایان را وارد کنید');
        if (end <= start) return alert('ساعت پایان باید بعد از ساعت شروع باشد');
        
        $btn.prop('disabled', true);
        $.post(ajaxUrl, {
            action: 'persian_oa_task_add_time_log',
            task_id: taskId,
            date: date,
            start: start,
            end: end,
            description: desc,
            nonce: nonce
        }, function(res) {
            if(res.success) location.reload();
            else {
                alert((res.data && res.data.message) || res.message || 'خطا');
                $btn.prop('disabled', false);
            }
        }).fail(function() {
            alert('خطا در ارتباط با سرور');
            $btn.prop('disabled', false);
        });
    });
    
    // Simple client-side search for list view
    $('#persian-oa-task-search-list').on('keyup', function() {
        var value = $(this).val().toLowerCase();
        $('.persian-oa-task-item').filter(function() {
            var text = $(this).find('.persian-oa-task-title').text().toLowerCase();
            $(this).toggle(text.indexOf(value) > -1);
        });
    });
    
    // Close Modal
    $('.close-modal').click(function() {
        $(this).closest('.persian-oa-modal-overlay').fadeOut();
    });

    // Comments & Uploads
    $('#persian-oa-upload-trigger').click(function(e) {
        e.preventDefault();
        $('#persian-oa-comment-file').trigger('click');
    });

    $('#persian-oa-comment-file').on('change', function() {
        const file = this.files && this.files[0];
        $('#persian-oa-attachment-name').text(file ? file.name : '');
    });

    $('#persian-oa-submit-comment').click(function(e) {
        e.preventDefault();
        const text = $('#persian-oa-new-comment').val();
        const fileInput = document.getElementById('persian-oa-comment-file');
        const file = fileInput && fileInput.files ? fileInput.files[0] : null;
        
        if (!text && !file) return;
        
        const $btn = $(this);
        $btn.prop('disabled', true).text('در حال ارسال...');

        const data = new FormData();
        data.append('action', 'persian_oa_task_add_comment');
        data.append('task_id', taskId);
        data.append('comment', text);
        data.append('nonce', nonce);
        if (file) {
            data.append('attachment', file);
        }
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: data,
            processData: false,
            contentType: false
        }).done(function(res) {
            if (res.success) {
                location.reload();
                return;
            }
            alert(res.message || 'خطا در ثبت نظر');
            $btn.prop('disabled', false).text('ارسال');
        }).fail(function() {
            alert('خطا در ارتباط با سرور');
            $btn.prop('disabled', false).text('ارسال');
        });
    });
});

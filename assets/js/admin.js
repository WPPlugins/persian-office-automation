/**
 * Office Automation - Admin JavaScript
 * Modern interactions and animations
 */

(function($) {
    'use strict';

    const PersianOA = {
        init: function() {
            this.bindEvents();
            this.initAnimations();
            this.initCirculationModal();
        },

        initCirculationModal: function() {
            if ($('#circulationModal').length === 0) {
                $('body').append(`
                    <div id="circulationModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:100000; align-items:center; justify-content:center;">
                        <div class="persian-oa-card" style="width:90%; max-width:800px; max-height:90vh; overflow-y:auto; position:relative; margin: 20px auto;">
                            <div style="padding:20px; border-bottom:1px solid #eee; display:flex; justify-content:space-between; align-items:center;">
                                <h3 style="margin:0;">📊 نمودار گردش نامه</h3>
                                <button onclick="closeModal('circulationModal')" style="background:none; border:none; font-size:24px; cursor:pointer;">&times;</button>
                            </div>
                            <div id="circulationContent" style="padding:20px; text-align:center;">
                                <div class="persian-oa-loading">در حال بارگذاری...</div>
                            </div>
                        </div>
                    </div>
                `);
            }
        },

        bindEvents: function() {
            // Modal controls
            window.openModal = function(id) {
                $('#' + id).fadeIn(300);
                $('body').css('overflow', 'hidden');
            };

            window.closeModal = function(id) {
                $('#' + id).fadeOut(300);
                $('body').css('overflow', '');
            };

            // Close modal on overlay click
            $(document).on('click', '[id$="Modal"]', function(e) {
                if ($(e.target).is('[id$="Modal"]')) {
                    $(this).fadeOut(300);
                    $('body').css('overflow', '');
                }
            });

            // Smooth scroll
            $('a[href^="#"]').on('click', function(e) {
                const href = $(this).attr('href');
                
                // Only handle valid ID selectors
                if (href && href.startsWith('#') && href.length > 1) {
                    e.preventDefault();
                    try {
                        const target = $(href);
                        if (target.length) {
                            $('html, body').animate({
                                scrollTop: target.offset().top - 100
                            }, 600);
                        }
                    } catch(err) {
                        // Ignore invalid selectors
                    }
                }
            });
        },

        initAnimations: function() {
            // Animate stats on scroll
            const observerOptions = {
                threshold: 0.2,
                rootMargin: '0px 0px -50px 0px'
            };

            const observer = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    if (entry.isIntersecting) {
                        entry.target.style.opacity = '1';
                        entry.target.style.transform = 'translateY(0)';
                        observer.unobserve(entry.target);
                    }
                });
            }, observerOptions);

            document.querySelectorAll('.persian-oa-card, .persian-oa-stat-card').forEach(function(card) {
                if (card.classList.contains('persian-oa-paper')) {
                    return;
                }
                card.style.opacity = '0';
                card.style.transform = 'translateY(30px)';
                card.style.transition = 'all 0.6s cubic-bezier(0.16, 1, 0.3, 1)';
                observer.observe(card);
            });
        },

        // Notification system
        notify: function(message, type = 'success') {
            const colors = {
                success: '#10b981',
                error: '#ef4444',
                warning: '#f59e0b',
                info: '#3b82f6'
            };

            const notification = $('<div>')
                .css({
                    position: 'fixed',
                    top: '20px',
                    right: '20px',
                    padding: '16px 24px',
                    background: colors[type],
                    color: 'white',
                    borderRadius: '12px',
                    boxShadow: '0 10px 25px rgba(0,0,0,0.2)',
                    zIndex: 100001,
                    fontWeight: '600',
                    fontSize: '15px',
                    maxWidth: '400px',
                    animation: 'slideInRight 0.4s ease-out'
                })
                .text(message)
                .appendTo('body');

            setTimeout(function() {
                notification.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 4000);
        }
    };

    // Circulation graph (letter flow between users)
    window.viewCirculation = function(id) {
        openModal('circulationModal');
        $('#circulationContent').html('<div style="padding:40px;">در حال بارگذاری اطلاعات...</div>');

        $.post(persianOaData.ajaxUrl, {
            action: 'persian_oa_get_circulation_history',
            nonce: persianOaData.cartable_nonce,
            correspondence_id: id
        }, function(response) {
            if (response.success) {
                renderCirculationGraph(response.data.history);
            } else {
                $('#circulationContent').empty().append($('<div style="color:red; padding:20px;"></div>').text((response.data && response.data.message) || 'خطا در دریافت اطلاعات'));
            }
        }).fail(function() {
            $('#circulationContent').html('<div style="color:red; padding:20px;">خطا در ارتباط با سرور</div>');
        });
    };

    // Mermaid labels must not contain quotes, brackets or markup from user input.
    function mermaidText(value, maxLength) {
        let text = String(value || '').replace(/["'`<>\[\]{}()|#;]/g, ' ').replace(/\s+/g, ' ').trim();
        if (maxLength && text.length > maxLength) {
            text = text.substring(0, maxLength) + '…';
        }
        return text;
    }

    function renderCirculationGraph(history) {
        if (!history || history.length === 0) {
            $('#circulationContent').html('<div style="padding:40px;">گردشی برای این نامه ثبت نشده است.</div>');
            return;
        }

        // One node per step keeps back-and-forth referrals readable as a timeline.
        let graph = 'graph TD\n';
        graph += 'classDef step fill:#fff,stroke:#333,stroke-width:1px;\n';
        let lastNode = null;

        history.forEach(function(item, i) {
            const date = new Date(String(item.timestamp).replace(' ', 'T')).toLocaleDateString('fa-IR');
            const isCreate = item.type === 'created';
            const name = mermaidText(isCreate ? item.user_name : item.target_name, 40);
            const nodeId = 'S' + i;

            graph += nodeId + '["👤 ' + name + '<br/><small>' + mermaidText(date) + '</small>"]:::step\n';
            if (isCreate) {
                graph += 'Start((شروع)) -->|ایجاد| ' + nodeId + '\n';
            } else if (lastNode) {
                const label = mermaidText(item.details || (item.type === 'response' ? 'پاسخ' : 'ارجاع'), 24) || 'ارجاع';
                const arrow = item.type === 'response' ? ' -.->|"' : ' -->|"';
                graph += lastNode + arrow + label + '"| ' + nodeId + '\n';
            }
            lastNode = nodeId;
        });

        const $container = $('<div class="mermaid"></div>').text(graph);
        $('#circulationContent').empty().append($container);
        if (typeof mermaid !== 'undefined') {
            mermaid.init(undefined, $container.get(0));
        }
    }
    // --- Settings Page Logic ---
    if ($('#persian_oa_icon_preview').length) {
        window.handleIconPreview = function(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    var preview = document.getElementById('persian_oa_icon_preview');
                    preview.innerHTML = '<div style="position: relative; display: inline-block;"><img src="' + e.target.result + '" alt="پیش‌نمایش آیکون" style="width: 56px; height: 56px; object-fit: contain; border-radius: var(--persian-oa-radius-lg); border: 2px solid var(--persian-oa-gray-200); padding: 4px; background: white;"><button type="button" onclick="removeIcon()" style="position: absolute; top: -8px; right: -8px; background: var(--persian-oa-danger); color: white; border: none; border-radius: 50%; width: 24px; height: 24px; cursor: pointer; font-size: 14px; line-height: 1;">×</button></div>';
                    document.getElementById('persian_oa_title_icon_remove').value = '0';
                };
                reader.readAsDataURL(input.files[0]);
            }
        };

        window.removeIcon = function() {
            document.getElementById('persian_oa_icon_preview').innerHTML = '';
            document.getElementById('persian_oa_title_icon').value = '';
            document.getElementById('persian_oa_title_icon_remove').value = '1';
        };
    }

    if ($('#persian-oa-categories-container').length) {
        window.addCategory = function() {
            const container = document.getElementById('persian-oa-categories-container');
            const index = container.children.length + 1000;
            
            const div = document.createElement('div');
            div.className = 'persian-oa-category-row';
            div.style.cssText = 'display: flex; gap: 12px; align-items: center;';
            div.innerHTML = `
                <input type="hidden" name="categories[${index}][key]" value="">
                <input type="text" name="categories[${index}][label]" class="persian-oa-input" placeholder="عنوان دسته‌بندی جدید" required>
                <button type="button" class="persian-oa-btn persian-oa-btn-danger persian-oa-btn-sm" onclick="this.parentElement.remove()" style="background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca;">
                    حذف
                </button>
            `;
            container.appendChild(div);
        };
    }

    // --- Workflow Builder Logic (Settings Page) ---
    // Only init if needed
    if ($('#workflow-form').length) {
        // Variables will be populated via wp_localize_script or inline (since we removed inline, we need to pass them)
        // But wait, the data (roles, workflows) is dynamic from PHP.
        // We should output it via wp_add_inline_script or localize_script in SettingsController.
        // Since I already removed the inline script block, I need to make sure the data is available.
        // The inline script I removed contained: `const availableRoles = ...; let currentWorkflows = ...;`
        
        // I should have kept the data definition but moved functions.
        // Or better: use wp_localize_script in SettingsController to pass this data.
        
        // Let's assume we will add wp_localize_script in SettingsController.php to pass 'persianOaWorkflowData'.
        
        let availableRoles = {};
        let currentWorkflows = [];
        
        if (typeof persianOaWorkflowData !== 'undefined') {
            availableRoles = persianOaWorkflowData.roles || {};
            currentWorkflows = persianOaWorkflowData.workflows || [];
        }

        window.openWorkflowModal = function(reset = true) {
            const modal = document.getElementById('workflowModal');
            if (reset) {
                document.getElementById('wf_id').value = '';
                document.getElementById('wf_name').value = '';
                document.getElementById('wf_description').value = '';
                document.getElementById('wf_sla').value = 24;
                document.getElementById('wf_active').checked = true;
                document.getElementById('wf_steps_container').innerHTML = '';
                addWorkflowStep(); 
            }
            modal.style.display = 'block';
        };

        window.closeWorkflowModal = function() {
            document.getElementById('workflowModal').style.display = 'none';
        };

        window.addWorkflowStep = function(data = null) {
            const container = document.getElementById('wf_steps_container');
            const stepIndex = container.children.length + 1;
            
            const div = document.createElement('div');
            div.className = 'step-item';
            div.innerHTML = `
                <div class="step-handle">⋮⋮</div>
                <div class="step-content">
                    <div>
                        <label style="font-size: 12px; display: block; margin-bottom: 4px;">عنوان مرحله</label>
                        <input type="text" class="persian-oa-input step-title" placeholder="عنوان مرحله" value="${data ? data.title : 'مرحله ' + stepIndex}">
                    </div>
                    <div>
                        <label style="font-size: 12px; display: block; margin-bottom: 4px;">نوع تاییدکننده</label>
                        <select class="persian-oa-select step-type" onchange="toggleStepValueInput(this)">
                            <option value="role" ${data && data.type === 'role' ? 'selected' : ''}>نقش کاربری (Role)</option>
                            <option value="user" ${data && data.type === 'user' ? 'selected' : ''}>کاربر خاص</option>
                            <option value="manager" ${data && data.type === 'manager' ? 'selected' : ''}>مدیر مستقیم</option>
                        </select>
                    </div>
                    <div>
                        <label style="font-size: 12px; display: block; margin-bottom: 4px;">انتخاب مقدار</label>
                        <div class="step-value-container"></div>
                    </div>
                </div>
                <button type="button" class="button button-small" onclick="this.parentElement.remove(); reorderSteps();" style="color: #b32d2e;">حذف</button>
            `;
            
            container.appendChild(div);
            const typeSelect = div.querySelector('.step-type');
            updateStepValueInput(typeSelect, data ? data.value : '');
        };

        window.updateStepValueInput = function(select, value = '') {
            const container = select.parentElement.parentElement.querySelector('.step-value-container');
            const type = select.value;
            
            if (type === 'role') {
                let options = '<option value="">انتخاب نقش...</option>';
                for (const [slug, role] of Object.entries(availableRoles)) {
                    const selected = value === slug ? 'selected' : '';
                    options += `<option value="${slug}" ${selected}>${role.name}</option>`;
                }
                container.innerHTML = `<select class="persian-oa-select step-value">${options}</select>`;
            } else if (type === 'user') {
                const users = (typeof persianOaWorkflowData !== 'undefined' && persianOaWorkflowData.users) ? persianOaWorkflowData.users : {};
                const escHtml = function (text) {
                    return String(text).replace(/[&<>"']/g, function (ch) {
                        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
                    });
                };
                let options = '<option value="">انتخاب کاربر...</option>';
                for (const [id, name] of Object.entries(users)) {
                    const selected = String(value) === String(id) ? 'selected' : '';
                    options += `<option value="${escHtml(id)}" ${selected}>${escHtml(name)}</option>`;
                }
                container.innerHTML = `<select class="persian-oa-select step-value">${options}</select>`;
            } else {
                container.innerHTML = `<input type="text" class="persian-oa-input step-value" disabled value="خودکار" style="background: #eee;">`;
            }
        };

        window.toggleStepValueInput = function(select) {
            updateStepValueInput(select);
        };

        window.reorderSteps = function() {
            const container = document.getElementById('wf_steps_container');
            Array.from(container.children).forEach((child, index) => {
                const titleInput = child.querySelector('.step-title');
                if (titleInput.value.startsWith('مرحله ')) {
                    titleInput.value = 'مرحله ' + (index + 1);
                }
            });
        };

        window.editWorkflow = function(wf) {
            openWorkflowModal(false);
            document.getElementById('wf_id').value = wf.id;
            document.getElementById('wf_name').value = wf.name;
            document.getElementById('wf_description').value = wf.description || '';
            document.getElementById('wf_sla').value = wf.sla;
            document.getElementById('wf_active').checked = wf.is_active;
            
            const container = document.getElementById('wf_steps_container');
            container.innerHTML = '';
            
            if (wf.steps && wf.steps.length > 0) {
                wf.steps.forEach(step => addWorkflowStep(step));
            } else {
                addWorkflowStep();
            }
        };

        window.deleteWorkflow = function(id) {
            if (confirm('آیا از حذف این گردش کار اطمینان دارید؟')) {
                currentWorkflows = currentWorkflows.filter(w => w.id !== id);
                refreshWorkflowList();
            }
        };

        window.saveWorkflowToMemory = function() {
            const id = document.getElementById('wf_id').value || 'wf_' + Date.now();
            const name = document.getElementById('wf_name').value;
            if (!name) {
                alert('نام فرآیند الزامی است');
                return;
            }

            const steps = [];
            document.querySelectorAll('.step-item').forEach((item, index) => {
                const typeSelect = item.querySelector('.step-type');
                const valueInput = item.querySelector('.step-value');
                
                steps.push({
                    step: index + 1,
                    title: item.querySelector('.step-title').value,
                    type: typeSelect.value,
                    value: valueInput ? valueInput.value : ''
                });
            });

            const wf = {
                id: id,
                name: name,
                description: document.getElementById('wf_description').value,
                sla: parseInt(document.getElementById('wf_sla').value) || 24,
                is_active: document.getElementById('wf_active').checked,
                steps: steps
            };

            const existingIndex = currentWorkflows.findIndex(w => w.id === id);
            if (existingIndex >= 0) {
                currentWorkflows[existingIndex] = wf;
            } else {
                currentWorkflows.push(wf);
            }

            refreshWorkflowList();
            closeWorkflowModal();
        };

        window.refreshWorkflowList = function() {
            const tbody = document.getElementById('workflow-list-body');
            const table = document.getElementById('workflow-list-table');
            const emptyState = document.getElementById('workflow-empty-state');
            if (!tbody) {
                return;
            }
            tbody.innerHTML = '';

            if (emptyState) {
                emptyState.style.display = currentWorkflows.length === 0 ? '' : 'none';
            }
            if (table) {
                table.style.display = currentWorkflows.length === 0 ? 'none' : '';
            }

            const escHtml = function (text) {
                return String(text || '').replace(/[&<>"']/g, function (ch) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
                });
            };
            
            currentWorkflows.forEach(wf => {
                const status = wf.is_active ? 
                    '<span class="persian-oa-badge persian-oa-badge-success">فعال</span>' : 
                    '<span class="persian-oa-badge persian-oa-badge-danger">غیرفعال</span>';
                const safeId = escHtml(wf.id);
                const safeName = escHtml(wf.name);
                const stepsCount = Array.isArray(wf.steps) ? wf.steps.length : 0;
                const safeSla = parseInt(wf.sla, 10) || 24;
                
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td style="padding: 15px;"><strong>${safeName}</strong></td>
                    <td style="padding: 15px;"><code>${safeId}</code></td>
                    <td style="padding: 15px;">${stepsCount} مرحله</td>
                    <td style="padding: 15px;">${safeSla}</td>
                    <td style="padding: 15px;">${status}</td>
                    <td style="padding: 15px; text-align: left;">
                        <button type="button" class="button edit-wf-btn" data-id="${safeId}">ویرایش</button>
                        <button type="button" class="button button-link-delete delete-wf-btn" data-id="${safeId}">حذف</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
            
            // Re-attach listeners for edit & delete buttons
            $('.edit-wf-btn').off('click').on('click', function() {
                const id = String($(this).data('id'));
                const wf = currentWorkflows.find(w => String(w.id) === id);
                if (wf) editWorkflow(wf);
            });
            $('.delete-wf-btn').off('click').on('click', function() {
                deleteWorkflow(String($(this).data('id')));
            });
        };

        window.prepareWorkflowData = function() {
            document.getElementById('persian_oa_workflow_definitions_input').value = JSON.stringify(currentWorkflows);
        };
        
        // Close modal when clicking outside
        $(window).click(function(event) {
            const modal = document.getElementById('workflowModal');
            if (event.target == modal) {
                modal.style.display = "none";
            }
        });
    }
    $(document).ready(function() {
        PersianOA.init();
        window.PersianOA = PersianOA;
    });

})(jQuery);

// ===== Letterhead / سربرگ Functions =====

/**
 * Toggle letterhead mode for a paper element.
 * paperId     - id of the paper container div
 * toggleBtnId - id of the toggle button
 */
window.toggleLetterheadMode = function( paperId, toggleBtnId ) {
    paperId     = paperId     || 'persian-oa-paper-content';
    toggleBtnId = toggleBtnId || 'persian-oa-letterhead-toggle';

    var paper  = document.getElementById( paperId );
    var btn    = document.getElementById( toggleBtnId );
    var header = document.getElementById( paperId + '-lh-header' );
    var footer = document.getElementById( paperId + '-lh-footer' );

    if ( ! paper ) { return; }

    paper.classList.toggle( 'persian-oa-letterhead-mode' );

    if ( paper.classList.contains( 'persian-oa-letterhead-mode' ) ) {
        if ( btn ) {
            btn.innerHTML = '📝 حالت عادی';
            btn.classList.add( 'persian-oa-btn-primary' );
            btn.classList.remove( 'persian-oa-btn-outline' );
        }
        if ( header ) { header.style.display = 'flex'; }
        if ( footer ) {
            var shouldShowFooter = footer.getAttribute( 'data-show-footer' ) !== '0';
            footer.style.display = shouldShowFooter ? 'block' : 'none';
        }
    } else {
        if ( btn ) {
            btn.innerHTML = '📝 سربرگ';
            btn.classList.remove( 'persian-oa-btn-primary' );
            btn.classList.add( 'persian-oa-btn-outline' );
        }
        if ( header ) { header.style.display = 'none'; }
        if ( footer ) { footer.style.display = 'none'; }
    }
};

/**
 * Switch to a different letterhead template (by ID) inside a given paper.
 */
window.switchLetterhead = function( lhId, paperId ) {
    if ( typeof persianOaLetterheads === 'undefined' ) { return; }
    var lh = persianOaLetterheads[ lhId ];
    if ( ! lh ) { return; }

    paperId = paperId || 'persian-oa-paper-content';
    var paper  = document.getElementById( paperId );
    var header = document.getElementById( paperId + '-lh-header' );
    var footer = document.getElementById( paperId + '-lh-footer' );
    if ( ! header ) { return; }

    // Update logo
    var logoImg = header.querySelector( '.persian-oa-lh-logo' );
    if ( logoImg ) {
        if ( lh.show_logo && lh.logo_url ) {
            logoImg.setAttribute( 'src', lh.logo_url );
            logoImg.style.display = '';
        } else {
            logoImg.removeAttribute( 'src' );
            logoImg.style.display = 'none';
        }
    }

    // Update text fields
    var orgNameEl = header.querySelector( '.persian-oa-lh-org-name' );
    if ( orgNameEl ) { orgNameEl.textContent = lh.org_name || ''; }

    var orgSubEl = header.querySelector( '.persian-oa-lh-org-subtitle' );
    if ( orgSubEl ) {
        orgSubEl.textContent = lh.org_sub || '';
        orgSubEl.style.display = lh.org_sub ? '' : 'none';
    }

    var basmalaEl = header.querySelector( '.persian-oa-lh-basmala' );
    if ( basmalaEl ) {
        basmalaEl.textContent = lh.basmala || '';
        var centerWrap = basmalaEl.closest( '.persian-oa-lh-center' );
        if ( centerWrap ) {
            centerWrap.style.display = lh.show_basmala ? '' : 'none';
        }
    }

    // Update colors
    var color = lh.color || '#000000';
    var divider = header.querySelector( '.persian-oa-lh-divider' );
    if ( divider ) { divider.style.borderColor = color; }

    // Update footer
    if ( footer ) {
        footer.style.borderTopColor = color;
        footer.setAttribute( 'data-show-footer', lh.show_footer ? '1' : '0' );
        var footerTxt = footer.querySelector( '.persian-oa-lh-footer-content' );
        if ( footerTxt ) { footerTxt.textContent = lh.footer_text || ''; }
        var isActive = paper && paper.classList.contains( 'persian-oa-letterhead-mode' );
        footer.style.display = ( lh.show_footer && isActive ) ? 'block' : 'none';
    }

    // Sync official export / PDF link with the selected letterhead
    document.querySelectorAll( '[data-persian-oa-export-link]' ).forEach( function( link ) {
        try {
            var url = new URL( link.href, window.location.origin );
            url.searchParams.set( 'letterhead_id', String( lhId ) );
            link.href = url.toString();
        } catch ( err ) {
            // Ignore malformed URLs
        }
    } );
};

// ===== Add CSS animations
const persianOaAnimationStyle = document.createElement('style');
persianOaAnimationStyle.textContent = `
    @keyframes slideInRight {
        from {
            opacity: 0;
            transform: translateX(-30px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    
    @keyframes scaleIn {
        from {
            opacity: 0;
            transform: scale(0.9);
        }
        to {
            opacity: 1;
            transform: scale(1);
        }
    }
`;
document.head.appendChild(persianOaAnimationStyle);


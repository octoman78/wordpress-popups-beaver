////////////////////////////////////////////////////////////
// Initialize one controller for all eligible popup dialogs //
////////////////////////////////////////////////////////////
(function () {
    'use strict';

    function initializePopups() {
        if (window.mysitePopupsInitialized) {
            return;
        }
        window.mysitePopupsInitialized = true;

        const dialogs = Array.from(document.querySelectorAll('dialog[data-announcement-modal]'));
        const queue = [];
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const closeDuration = 750; // Matches the transition duration in popups.css.
        let activePopup = null;

        ////////////////////////////////////////////////////////////
        // Preserve Beaver Builder row widths within the viewport //
        ////////////////////////////////////////////////////////////
        function syncPopupWidth(modal) {
            const rows = Array.from(modal.querySelectorAll(
                '.site-announcement__content > .fl-builder-content > .fl-row'
            ));
            // Builder can constrain the outer row or its inner content container.
            const widths = rows.map(row => {
                const constrained = row.classList.contains('fl-row-fixed-width')
                    ? row : row.querySelector(':scope > .fl-row-content-wrap > .fl-row-content.fl-row-fixed-width');
                const maximum = constrained ? window.getComputedStyle(constrained).maxWidth : '';
                return /^\d+(\.\d+)?px$/.test(maximum)
                    ? parseFloat(maximum) : 0;
            });
            const width = widths.length && widths.every(value => value > 0)
                ? Math.max(...widths) + 'px' : '100%';
            modal.style.setProperty('--site-announcement-width', width);
        }

        ////////////////////////////////////////////////////////////
        // Refresh Builder widths when responsive breakpoints change //
        ////////////////////////////////////////////////////////////
        window.addEventListener('resize', function () {
            dialogs.forEach(syncPopupWidth);
        });

        ////////////////////////////////////////////////////////////
        // Read dismissal cookies without failing on malformed data //
        ////////////////////////////////////////////////////////////
        function getCookie(name) {
            try {
                const prefix = name + '=';
                const cookie = document.cookie.split(';').map(value => value.trim())
                    .find(value => value.startsWith(prefix));
                return cookie ? decodeURIComponent(cookie.slice(prefix.length)) : null;
            } catch (error) {
                return null;
            }
        }

        ////////////////////////////////////////////////////////////
        // Remember explicit acceptance or close-button dismissal //
        ////////////////////////////////////////////////////////////
        function setCookie(popup, value) {
            const secure = window.location.protocol === 'https:' ? '; Secure' : '';
            try {
                document.cookie = popup.cookieName + '=' + encodeURIComponent(value)
                    + '; Max-Age=' + Math.floor(popup.cookieDays * 86400)
                    + '; Path=/; SameSite=Lax' + secure;
            } catch (error) {
                // A visitor blocking cookies can still close the popup.
            }
        }

        ////////////////////////////////////////////////////////////
        // Validate duration and delay values read from the HTML //
        ////////////////////////////////////////////////////////////
        function numberOrDefault(value, fallback, minimum, maximum) {
            if (value === undefined || value === null || value === '') {
                return fallback;
            }
            const number = Number(value);
            return Number.isFinite(number) && number >= minimum
                ? Math.min(number, maximum) : fallback;
        }

        ////////////////////////////////////////////////////////////
        // Skip dialogs that were already accepted or dismissed //
        ////////////////////////////////////////////////////////////
        function wasDismissed(popup) {
            return ['accepted', 'dismissed'].includes(getCookie(popup.cookieName));
        }

        ////////////////////////////////////////////////////////////
        // Keep page scrolling locked only while a popup is open //
        ////////////////////////////////////////////////////////////
        function setScrollLocked(locked) {
            document.documentElement.classList.toggle('site-announcement-open', locked);
            document.body.classList.toggle('site-announcement-open', locked);
        }

        ////////////////////////////////////////////////////////////
        // Open eligible popups sequentially after each popup delay //
        ////////////////////////////////////////////////////////////
        function showNextPopup() {
            if (activePopup) {
                return;
            }
            const popup = queue.shift();
            if (!popup) {
                return;
            }
            if (!popup.modal.isConnected || wasDismissed(popup)) {
                showNextPopup();
                return;
            }
            activePopup = popup;
            window.setTimeout(function () {
                // A different browser tab may have dismissed this popup during its delay.
                if (!popup.modal.isConnected || wasDismissed(popup)) {
                    activePopup = null;
                    showNextPopup();
                    return;
                }
                popup.previousFocus = document.activeElement;
                document.documentElement.classList.remove('site-announcement-keyboard-focus');
                try {
                    syncPopupWidth(popup.modal);
                    popup.modal.showModal();
                } catch (error) {
                    activePopup = null;
                    showNextPopup();
                    return;
                }
                setScrollLocked(true);
                // Allow the initial hidden state to paint before transitioning in.
                window.requestAnimationFrame(function () {
                    window.requestAnimationFrame(function () {
                        if (popup.modal.open && !popup.closing) {
                            popup.modal.classList.add('is-visible');
                        }
                    });
                });
            }, popup.openDelay);
        }

        ////////////////////////////////////////////////////////////
        // Animate popup dismissal before closing the native dialog //
        ////////////////////////////////////////////////////////////
        function closePopup(popup, reason) {
            if (!popup.modal.open || popup.closing) {
                return;
            }
            popup.closing = true;
            popup.modal.classList.remove('is-visible');
            popup.modal.classList.add('is-closing');
            popup.closeTimer = window.setTimeout(function () {
                if (popup.modal.open) {
                    popup.modal.close(reason);
                }
            }, reducedMotion.matches ? 0 : closeDuration);
        }

        ////////////////////////////////////////////////////////////
        // Map acceptance and bypass classes onto popup controls //
        ////////////////////////////////////////////////////////////
        function markPopupActionButtons(modal) {
            const buttonSelector = 'a, button, [role="button"]';
            modal.querySelectorAll('.modal-accept, .modal-bypass').forEach(function (element) {
                // Beaver Builder's CSS class field usually targets the module wrapper.
                const buttons = element.matches(buttonSelector)
                    ? [element] : element.querySelectorAll(buttonSelector);
                buttons.forEach(function (button) {
                    if (element.classList.contains('modal-accept')) {
                        button.setAttribute('data-announcement-accept', '');
                    }
                    if (element.classList.contains('modal-bypass')) {
                        button.setAttribute('data-announcement-bypass', '');
                    }
                });
            });
        }

        ////////////////////////////////////////////////////////////
        // Bind acceptance, dismissal, Escape, and backdrop actions //
        ////////////////////////////////////////////////////////////
        dialogs.forEach(function (modal) {
            syncPopupWidth(modal);
            markPopupActionButtons(modal);
            const cookieName = modal.dataset.cookieName;
            if (!cookieName || typeof modal.showModal !== 'function') {
                return;
            }
            const popup = {
                modal,
                cookieName,
                cookieDays: numberOrDefault(modal.dataset.cookieDays, 30, 1, 36500),
                openDelay: numberOrDefault(modal.dataset.openDelay, 0, 0, 2147483647),
                closing: false,
                closeTimer: null,
                previousFocus: null,
            };
            if (wasDismissed(popup)) {
                return;
            }

            modal.addEventListener('click', function (event) {
                // Also recognize classes/buttons added after the popup initialized.
                markPopupActionButtons(modal);
                const button = event.target.closest('[data-announcement-accept], [data-announcement-dismiss], [data-announcement-bypass]');
                if (button && modal.contains(button)) {
                    if (!modal.open || popup.closing) {
                        return;
                    }
                    ////////////////////////////////////////////////////////////
                    // Bypass this popup like Escape without saving a cookie //
                    ////////////////////////////////////////////////////////////
                    if (button.hasAttribute('data-announcement-bypass')) {
                        closePopup(popup, 'dismissed');
                        return;
                    }
                    const reason = button.hasAttribute('data-announcement-accept') ? 'accepted' : 'dismissed';
                    setCookie(popup, reason);
                    closePopup(popup, reason);
                    return;
                }
                const bounds = modal.getBoundingClientRect();
                if (event.target === modal && (event.clientX < bounds.left || event.clientX > bounds.right
                    || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
                    closePopup(popup, 'dismissed');
                }
            });
            // Escape/backdrop dismiss for this visit without writing a cookie.
            modal.addEventListener('cancel', function (event) {
                event.preventDefault();
                closePopup(popup, 'dismissed');
            });
            modal.addEventListener('pointerdown', function () {
                document.documentElement.classList.remove('site-announcement-keyboard-focus');
            });
            modal.addEventListener('close', function () {
                window.clearTimeout(popup.closeTimer);
                modal.classList.remove('is-visible', 'is-closing');
                popup.closing = false;
                if (activePopup === popup) {
                    activePopup = null;
                    setScrollLocked(false);
                    document.documentElement.classList.remove('site-announcement-keyboard-focus');
                    if (popup.previousFocus && popup.previousFocus.isConnected) {
                        popup.previousFocus.focus({ preventScroll: true });
                    }
                    showNextPopup();
                }
            });
            queue.push(popup);
        });

        ////////////////////////////////////////////////////////////
        // Find visible, enabled popup controls in keyboard order //
        ////////////////////////////////////////////////////////////
        function getPopupTabStops(modal) {
            const selector = 'a[href], area[href], button, input, select, textarea, '
                + 'iframe, object, embed, [tabindex], [contenteditable], '
                + 'audio[controls], video[controls], summary';
            const controls = Array.from(modal.querySelectorAll(selector)).filter(function (control) {
                const style = window.getComputedStyle(control);
                return control.tabIndex >= 0 && !control.matches(':disabled')
                    && !control.closest('[hidden], [inert]')
                    && control.getClientRects().length > 0
                    && style.visibility !== 'hidden' && style.visibility !== 'collapse';
            });
            // A radio group has one Tab stop: its checked or first eligible radio.
            return controls.filter(function (control) {
                if (!control.matches('input[type="radio"]') || !control.name) {
                    return true;
                }
                const group = controls.filter(candidate => candidate.matches('input[type="radio"]')
                    && candidate.name === control.name && candidate.form === control.form);
                return control === (group.find(candidate => candidate.checked) || group[0]);
            }).sort(function (first, second) {
                const firstOrder = first.tabIndex > 0 ? first.tabIndex : Infinity;
                const secondOrder = second.tabIndex > 0 ? second.tabIndex : Infinity;
                return firstOrder === secondOrder ? 0 : firstOrder - secondOrder;
            });
        }

        ////////////////////////////////////////////////////////////
        // Keep Tab and Shift+Tab cycling inside the open popup //
        ////////////////////////////////////////////////////////////
        document.addEventListener('keydown', function (event) {
            if (!activePopup || !activePopup.modal.open || event.key !== 'Tab'
                || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }
            document.documentElement.classList.add('site-announcement-keyboard-focus');
            // Recalculate on each Tab so forms and dynamically changed content work.
            const modal = activePopup.modal;
            const controls = getPopupTabStops(modal);
            const first = controls[0];
            const last = controls[controls.length - 1];
            const focused = document.activeElement;

            if (!controls.length) {
                event.preventDefault();
                modal.focus({ preventScroll: true });
            } else if (!controls.includes(focused)) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            } else if (event.shiftKey && focused === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && focused === last) {
                event.preventDefault();
                first.focus();
            }
        }, true);
        showNextPopup();
    }

    ////////////////////////////////////////////////////////////
    // Start after dialog markup is ready for initialization //
    ////////////////////////////////////////////////////////////
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializePopups, { once: true });
    } else {
        initializePopups();
    }
}());

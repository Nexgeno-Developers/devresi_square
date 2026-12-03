/**
 * Book a demo: saves the enquiry, then opens Calendly so the visitor can pick the meeting time.
 * Calendly sends the calendar invite and notifications; we only record that a time was booked.
 */
(function () {
    const CALENDLY = 'https://calendly.com';
    let active = null; // the booking whose Calendly window is open
    let assets = null;

    bindDialog();
    document.querySelectorAll('form[data-book-demo]').forEach(bindForm);

    window.addEventListener('message', function (event) {
        if (event.origin !== CALENDLY || !event.data || event.data.event !== 'calendly.event_scheduled' || !active) {
            return;
        }
        recordBooking(active, event.data.payload || {});
    });

    // The dialog waits in a <template> and is added to the page the first time it is opened.
    function demoDialog() {
        let dialog = document.getElementById('demo-dialog');
        if (dialog) {
            return dialog;
        }
        const template = document.getElementById('demo-dialog-template');
        if (!template) {
            return null;
        }
        document.body.appendChild(template.content.cloneNode(true));
        dialog = document.getElementById('demo-dialog');
        wireDialog(dialog);
        dialog.querySelectorAll('form[data-book-demo]').forEach(bindForm);

        return dialog;
    }

    function bindDialog() {
        if (!document.getElementById('demo-dialog') && !document.getElementById('demo-dialog-template')) {
            return;
        }
        if (document.getElementById('demo-dialog')) {
            wireDialog(document.getElementById('demo-dialog'));
        }
        document.querySelectorAll('[data-demo-open]').forEach(function (button) {
            button.addEventListener('click', function () {
                const dialog = demoDialog();
                if (!dialog) {
                    return;
                }
                if (window.__landingLenis) {
                    window.__landingLenis.stop();
                }
                dialog.showModal();
            });
        });
    }

    function wireDialog(dialog) {
        dialog.querySelector('[data-demo-close]').addEventListener('click', function () {
            dialog.close();
        });

        dialog.addEventListener('close', function () {
            if (window.__landingLenis) {
                window.__landingLenis.start();
            }
        });

        dialog.addEventListener('click', function (event) {
            if (event.target !== dialog) {
                return;
            }
            const rect = dialog.getBoundingClientRect();
            const inside = event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom;
            if (!inside) {
                dialog.close();
            }
        });
    }

    function bindForm(form) {
        const part = function (name) {
            return form.querySelector('[data-demo-' + name + ']');
        };
        const date = form.querySelector('[name="demo_date"]');
        if (date) {
            const now = new Date();
            date.min = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        }
        const firstMessage = part('message').textContent;
        let booking = null;

        part('pick').addEventListener('click', function () {
            openCalendly(form, booking);
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const submit = form.querySelector('[type="submit"]');
            part('error').hidden = true;
            part('success').hidden = true;
            part('schedule').hidden = true;
            submit.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: headers(form),
                    body: new FormData(form)
                });
                const data = await response.json().catch(function () { return {}; });
                if (!response.ok) {
                    const messages = data.errors ? Object.values(data.errors).flat() : [data.message || 'Please check the form and try again.'];
                    showError(form, messages.join(' '));
                    return;
                }
                form.reset();
                part('message').textContent = firstMessage;
                part('success').hidden = false;
                if (data.calendly) {
                    booking = data.calendly;
                    part('link').href = prefilledLink(booking);
                    part('schedule').hidden = false;
                    openCalendly(form, booking);
                }
            } catch (requestError) {
                showError(form, 'The request did not go through. Please try again.');
            } finally {
                submit.disabled = false;
            }
        });
    }

    function headers(form) {
        return {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value
        };
    }

    function showError(form, message) {
        const error = form.querySelector('[data-demo-error]');
        error.textContent = message;
        error.hidden = false;
    }

    function prefilledLink(booking) {
        const url = new URL(booking.url);
        url.searchParams.set('name', booking.prefill.name);
        url.searchParams.set('email', booking.prefill.email);
        return url.toString();
    }

    function openCalendly(form, booking) {
        if (!booking) {
            return;
        }
        active = { form: form, booking: booking };
        // Calendly's in-page widget sets its own cookies, so it waits for functional-cookie consent.
        // Without it, Calendly opens on its own site in a new tab.
        if (window.rsCookieConsent && !window.rsCookieConsent.allowed('functional')) {
            window.open(booking.url, '_blank', 'noopener');
            return;
        }
        loadCalendly().then(function () {
            closeHost(form); // an open dialog or modal would sit over Calendly or trap the keyboard
            window.Calendly.initPopupWidget({ url: booking.url, prefill: booking.prefill });
        }).catch(function () {
            showError(form, 'Calendly did not load here. Use the link to open it in a new tab.');
        });
    }

    function closeHost(form) {
        const dialog = form.closest('dialog');
        if (dialog && dialog.open) {
            dialog.close();
        }
        const modal = form.closest('.modal');
        if (modal && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modal).hide();
        }
    }

    function loadCalendly() {
        if (window.Calendly) {
            return Promise.resolve();
        }
        if (!assets) {
            assets = new Promise(function (resolve, reject) {
                const style = document.createElement('link');
                style.rel = 'stylesheet';
                style.href = 'https://assets.calendly.com/assets/external/widget.css';
                document.head.appendChild(style);

                const script = document.createElement('script');
                script.src = 'https://assets.calendly.com/assets/external/widget.js';
                script.onload = resolve;
                script.onerror = function () {
                    assets = null;
                    script.remove();
                    reject(new Error('Calendly unavailable'));
                };
                document.head.appendChild(script);
            });
        }
        return assets;
    }

    function recordBooking(current, payload) {
        const form = current.form;
        form.querySelector('[data-demo-message]').textContent = 'Your demo is booked. Calendly has emailed you the meeting details.';
        form.querySelector('[data-demo-success]').hidden = false;
        form.querySelector('[data-demo-schedule]').hidden = true;

        const body = new FormData();
        body.append('event_uri', (payload.event && payload.event.uri) || '');
        body.append('invitee_uri', (payload.invitee && payload.invitee.uri) || '');
        // The meeting already exists in Calendly, so a failure here costs only our own note of it.
        fetch(current.booking.booked_url, { method: 'POST', headers: headers(form), body: body }).catch(function () {});
    }
})();

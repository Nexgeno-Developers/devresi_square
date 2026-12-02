/**
 * Early access: opens the "Get early access" dialog and sends early-access forms without leaving the page.
 * Without JavaScript the forms post normally and the server shows the thank-you message.
 */
(function () {
    const dialog = document.getElementById('early-access-dialog');

    if (dialog) {
        document.querySelectorAll('[data-early-access-open]').forEach(function (button) {
            button.addEventListener('click', function (event) {
                event.preventDefault();
                if (window.__landingLenis) {
                    window.__landingLenis.stop();
                }
                dialog.showModal();
            });
        });

        dialog.querySelector('[data-ea-close]').addEventListener('click', function () {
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

    document.querySelectorAll('form[data-early-access]').forEach(function (form) {
        const error = form.querySelector('[data-ea-error]');
        const success = form.querySelector('[data-ea-success]');

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            error.hidden = true;
            success.hidden = true;

            // The browser's own checks first, so required fields are pointed out where they are.
            if (!form.reportValidity()) {
                return;
            }

            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value
                    },
                    body: new FormData(form)
                });
                const data = await response.json().catch(function () { return {}; });
                if (!response.ok) {
                    const messages = data.errors ? Object.values(data.errors).flat() : [data.message || 'Please check the form and try again.'];
                    showError(messages.join(' '));
                    return;
                }
                form.reset();
                success.textContent = data.message || 'Thanks - your interest has been registered.';
                success.hidden = false;
            } catch (requestError) {
                showError('The request did not go through. Please try again.');
            } finally {
                submit.disabled = false;
            }
        });

        function showError(message) {
            error.textContent = message;
            error.hidden = false;
        }
    });
})();

/**
 * Cookie consent for the public website.
 *
 * Strictly necessary cookies always load. Analytics, marketing and functional technologies stay off until the
 * visitor allows them: optional scripts are written as
 *   <script type="text/plain" data-cookie-category="analytics" data-src="https://…"></script>
 * and are only turned into real scripts after consent. Other code can ask window.rsCookieConsent.allowed('analytics')
 * or listen for the "rs:cookie-consent" event.
 *
 * The choice is stored in the first-party cookie rs_cookie_consent for 12 months, with its date and the consent
 * version. When the version changes (new categories or wording), visitors are asked again.
 */
(function () {
    const COOKIE = 'rs_cookie_consent';
    const CATEGORIES = ['analytics', 'marketing', 'functional'];
    const config = window.rsCookieConfig || { version: '1', secure: false };

    const banner = document.querySelector('[data-cc-banner]');
    const panel = document.querySelector('[data-cc-panel]');
    let consent = read();

    window.rsCookieConsent = {
        allowed: function (category) {
            return category === 'necessary' || !!(consent && consent[category]);
        },
        choice: function () {
            return consent ? Object.assign({}, consent) : null;
        },
        open: openPanel,
    };

    if (!consent) {
        showBanner();
    } else {
        activate();
    }

    document.addEventListener('click', function (event) {
        const target = event.target.closest('[data-cookie-settings], [data-cc-accept], [data-cc-reject], [data-cc-manage], [data-cc-save], [data-cc-close]');
        if (!target) {
            return;
        }
        if (target.matches('[data-cookie-settings], [data-cc-manage]')) {
            event.preventDefault();
            openPanel();
        } else if (target.matches('[data-cc-accept]')) {
            save({ analytics: true, marketing: true, functional: true }, target);
        } else if (target.matches('[data-cc-reject]')) {
            save({ analytics: false, marketing: false, functional: false }, target);
        } else if (target.matches('[data-cc-save]')) {
            const choice = {};
            CATEGORIES.forEach(function (category) {
                const box = panel.querySelector('[data-cc-toggle="' + category + '"]');
                choice[category] = !!(box && box.checked);
            });
            save(choice, target);
        } else if (target.matches('[data-cc-close]')) {
            panel.close();
        }
    });

    function save(choice, source) {
        consent = { v: config.version, necessary: true, at: new Date().toISOString() };
        CATEGORIES.forEach(function (category) {
            consent[category] = !!choice[category];
        });
        const parts = [
            COOKIE + '=' + encodeURIComponent(JSON.stringify(consent)),
            'Max-Age=' + 60 * 60 * 24 * 365,
            'Path=/',
            'SameSite=Lax',
        ];
        if (config.secure) {
            parts.push('Secure');
        }
        document.cookie = parts.join('; ');

        hideBanner();
        syncToggles();
        activate();
        document.dispatchEvent(new CustomEvent('rs:cookie-consent', { detail: window.rsCookieConsent.choice() }));

        if (panel && panel.open) {
            const saved = panel.querySelector('[data-cc-saved]');
            if (saved) {
                saved.hidden = false;
            }
            // Choosing in the panel confirms the save; the visitor closes it when they have read the note.
            if (source && source.closest('[data-cc-panel]')) {
                return;
            }
            panel.close();
        }
    }

    function read() {
        const match = document.cookie.split('; ').find(function (row) {
            return row.indexOf(COOKIE + '=') === 0;
        });
        if (!match) {
            return null;
        }
        try {
            const value = JSON.parse(decodeURIComponent(match.slice(COOKIE.length + 1)));

            return value && value.v === config.version ? value : null;
        } catch (error) {
            return null;
        }
    }

    function activate() {
        document.querySelectorAll('script[type="text/plain"][data-cookie-category]').forEach(function (placeholder) {
            if (!window.rsCookieConsent.allowed(placeholder.dataset.cookieCategory)) {
                return;
            }
            const script = document.createElement('script');
            Array.from(placeholder.attributes).forEach(function (attribute) {
                if (attribute.name !== 'type' && attribute.name !== 'data-src') {
                    script.setAttribute(attribute.name, attribute.value);
                }
            });
            if (placeholder.dataset.src) {
                script.src = placeholder.dataset.src;
            } else {
                script.textContent = placeholder.textContent;
            }
            placeholder.replaceWith(script);
        });
    }

    function openPanel() {
        if (!panel) {
            return;
        }
        syncToggles();
        const saved = panel.querySelector('[data-cc-saved]');
        if (saved) {
            saved.hidden = true;
        }
        if (!panel.open) {
            panel.showModal();
        }
    }

    function syncToggles() {
        if (!panel) {
            return;
        }
        CATEGORIES.forEach(function (category) {
            const box = panel.querySelector('[data-cc-toggle="' + category + '"]');
            if (box) {
                box.checked = !!(consent && consent[category]);
            }
        });
    }

    function showBanner() {
        if (banner) {
            banner.hidden = false;
        }
    }

    function hideBanner() {
        if (banner) {
            banner.hidden = true;
        }
    }
})();

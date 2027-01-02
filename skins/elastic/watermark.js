/**
 * Roundcube webmail watermark
 *
 * Copyright (c) The Roundcube Dev Team
 *
 * The contents are subject to the Creative Commons Attribution-ShareAlike
 * License. It is allowed to copy, distribute, transmit and to adapt the work
 * by keeping credits to the original autors in the README file.
 * See https://creativecommons.org/licenses/by-sa/3.0/ for details.
 *
 * @license magnet:?xt=urn:btih:90dc5c0be029de84e523b9b3922520e79e0e6f08&dn=cc0.txt CC0-1.0
 */

'use strict';

function import_css_vars() {
    const currentStyles = getComputedStyle(document.documentElement);
    const parentStyles = getComputedStyle(window.parent.document.documentElement);
    for (let i = 0; i < currentStyles.length; i++) {
        const property = currentStyles[i];

        if (property.startsWith('--rc-watermark-')) {
            const value = parentStyles.getPropertyValue(property);
            document.documentElement.style.setProperty(property, value);
        }
    }
}

try {
    if (document.cookie.indexOf('colorMode=dark') > -1
        || (document.cookie.indexOf('colorMode=light') === -1 && window.matchMedia('(prefers-color-scheme: dark)').matches)
    ) {
        document.documentElement.className += ' dark-mode';
    }

    // eslint-disable-next-line unicorn/prefer-top-level-await
    (async function () {
        if (window.parent.less) {
            await window.parent.less.pageLoadFinished;
        }

        import_css_vars();
    })();
} catch (e) {}

// @flow
import {viewRegistry} from 'sulu-admin-bundle/containers';
import XCommerceSettings from './containers/XCommerceSettings';

const FONT_BASE = '/bundles/xcommercesulu/fonts/';

function loadFonts() {
    if (document.getElementById('x-commerce-admin-fonts')) {
        return;
    }

    const faces = [
        ['Geist', 300, 'geist-300'],
        ['Geist', 400, 'geist-400'],
        ['Geist', 500, 'geist-500'],
        ['Geist', 600, 'geist-600'],
        ['Geist Mono', 400, 'geist-mono-400'],
        ['Geist Mono', 500, 'geist-mono-500'],
    ];

    const style = document.createElement('style');
    style.id = 'x-commerce-admin-fonts';
    style.textContent = faces
        .map(([family, weight, file]) =>
            `@font-face{font-family:'XC ${family}';src:url(${FONT_BASE}${file}.woff2) format('woff2');`
            + `font-weight:${weight};font-style:normal;font-display:swap}`
        )
        .join('');
    document.head && document.head.appendChild(style);
}

loadFonts();
viewRegistry.add('x_commerce_settings', XCommerceSettings);

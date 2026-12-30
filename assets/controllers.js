/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

import { startStimulusApp } from '@symfony/stimulus-bundle';

// Front-end controllers on public pages, loaded as their own <script type="module"> tag (see importmap.php), joining the one Stimulus application the other c975L bundles share
globalThis.c975lStimulusApp ??= startStimulusApp();
const app = globalThis.c975lStimulusApp;

// Dynamic import() keeps these lazy, without modulepreload; keys are the Stimulus identifiers used in data-controller
const LAZY_CONTROLLERS = {
    basket: () => import('./js/basket.js'),
    giftCard: () => import('./js/gift-card.js'),
    matomoOrder: () => import('./js/matomo-order.js'),
};

const registered = new Set();

// Registers only lazy controllers present in the document, late registration still picking up DOM elements
function registerPresentControllers() {
    for (const [identifier, load] of Object.entries(LAZY_CONTROLLERS)) {
        if (registered.has(identifier) || !document.querySelector(`[data-controller~="${identifier}"]`)) {
            continue;
        }

        registered.add(identifier);
        load().then((module) => app.register(identifier, module.default));
    }
}

registerPresentControllers();

// Turbo swaps <body> without rerunning this module, so lazy controllers must be registered on navigation
document.addEventListener('turbo:load', registerPresentControllers);

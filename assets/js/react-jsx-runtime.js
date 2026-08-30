/**
 * Bundled react/jsx-runtime for WordPress < 6.6, which has no core
 * `react-jsx-runtime` script handle. Exposes the same global core's own
 * handle provides (window.ReactJSXRuntime: jsx, jsxs, Fragment), so
 * build/index.js resolves either way. Registered by AdminModule only when
 * core has not registered the handle.
 */
import { jsx, jsxs, Fragment } from 'react/jsx-runtime';

window.ReactJSXRuntime = { jsx, jsxs, Fragment };

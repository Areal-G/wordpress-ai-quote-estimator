import '@testing-library/jest-dom/vitest';
import { afterEach, vi } from 'vitest';
import { cleanup } from '@testing-library/react';

// jsdom lays nothing out, so it has no scrolling to do; the view still asks.
window.Element.prototype.scrollIntoView = vi.fn();

afterEach(() => {
	cleanup();
	vi.useRealTimers();
	window.sessionStorage.clear();
	document.body.innerHTML = '';
});

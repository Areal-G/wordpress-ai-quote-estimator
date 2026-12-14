import '@testing-library/jest-dom/vitest';
import { afterEach, vi } from 'vitest';
import { cleanup } from '@testing-library/react';

afterEach(() => {
	cleanup();
	vi.useRealTimers();
	window.sessionStorage.clear();
	document.body.innerHTML = '';
});

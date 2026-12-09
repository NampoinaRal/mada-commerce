import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, vi } from 'vitest';

afterEach( () => {
	cleanup();
	delete window.madaCommerceAdmin;
} );

// Notices announce their text in a live region, which would duplicate every message in queries.
vi.mock( '@wordpress/a11y', () => ( { speak: vi.fn(), setup: vi.fn() } ) );

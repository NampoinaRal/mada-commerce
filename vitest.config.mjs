import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react-swc';

export default defineConfig( {
	plugins: [ react() ],
	test: {
		include: [
			'admin/js/src/**/*.test.{js,jsx}',
			'public/js/src/**/*.test.{js,jsx}',
		],
		environment: 'jsdom',
		globals: false,
		restoreMocks: true,
		setupFiles: [ './admin/js/src/test/setup.mjs' ],
		// Processed by Vitest, so that the mocks of the setup reach them.
		server: { deps: { inline: [ /@wordpress\// ] } },
	},
} );

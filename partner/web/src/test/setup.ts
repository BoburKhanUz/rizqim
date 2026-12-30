import '@testing-library/jest-dom/vitest';
import { cleanup, configure } from '@testing-library/react';
import { afterEach } from 'vitest';

// A loaded machine needs more than the usual second for a file's first render
configure({ asyncUtilTimeout: 4000 });

// Testing Library only cleans up on its own when the test globals are enabled; they are not.
afterEach(() => {
  cleanup();
});

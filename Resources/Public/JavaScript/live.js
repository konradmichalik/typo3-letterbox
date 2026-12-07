/*
 * This file is part of the "typo3_letterbox" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { poll } from '@konradmichalik/typo3-letterbox/state-poller.js';

// ES modules load once per frame, so the toolbar in the top frame and the module would each poll.
const toolbarDocument = () => {
  try {
    const top = window.top.document;

    return top !== document && top.querySelector('[data-letterbox-stamp]') !== null ? top : null;
  } catch {
    return null;
  }
};

/**
 * Hands every changed inbox state to onState: from the toolbar while it is shown, otherwise from an own poll.
 * Returns a function that asks for the current state at once.
 */
export const watchState = (stamp, onState) => {
  const top = toolbarDocument();
  if (top === null) {
    const url = window.TYPO3?.settings?.ajaxUrls?.letterbox_state;
    if (typeof url === 'string') {
      poll(url, stamp, onState);
    }
    // Without toolbar there is no badge to update at once.
    return () => {};
  }
  const listener = (event) => onState(event.detail);
  top.addEventListener('letterbox:changed', listener);
  // The top document outlives this frame, its listener must not call into a page that is gone.
  window.addEventListener('pagehide', (event) => {
    if (!event.persisted) {
      top.removeEventListener('letterbox:changed', listener);
    }
  });

  return () => top.dispatchEvent(new top.defaultView.CustomEvent('letterbox:refresh'));
};

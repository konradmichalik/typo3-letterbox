/*
 * This file is part of the "typo3_letterbox" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import Viewport from '@typo3/backend/viewport.js';
import { poll } from '@konradmichalik/typo3-letterbox/state-poller.js';

const MARKER = '[data-letterbox-stamp]';
let started = false;
let pending = null;

const replace = (toolbarItem, state) => {
  toolbarItem.querySelector('.toolbar-item-link').innerHTML = state.item;
  toolbarItem.querySelector('.dropdown-menu').innerHTML = state.dropDown;
};

// TYPO3 13 opens the menu with Bootstrap, TYPO3 14 as a native popover.
const isOpen = (menu) => menu.classList.contains('show') || menu.matches(':popover-open');

const whenClosed = (toolbarItem, callback) => {
  const toggle = toolbarItem.querySelector('.toolbar-item-link');
  const menu = toolbarItem.querySelector('.dropdown-menu');
  const onToggle = (event) => event.newState === 'closed' && done();
  const done = () => {
    toggle.removeEventListener('hidden.bs.dropdown', done);
    menu.removeEventListener('toggle', onToggle);
    callback();
  };
  toggle.addEventListener('hidden.bs.dropdown', done);
  menu.addEventListener('toggle', onToggle);
};

const apply = (state) => {
  const toolbarItem = document.querySelector(MARKER)?.closest('.toolbar-item');
  if (toolbarItem && typeof state.item === 'string') {
    // An open dropdown keeps its markup and focus until it closes, then the latest state is shown.
    if (!isOpen(toolbarItem.querySelector('.dropdown-menu'))) {
      replace(toolbarItem, state);
    } else {
      if (pending === null) {
        whenClosed(toolbarItem, () => {
          replace(toolbarItem, pending);
          pending = null;
        });
      }
      pending = state;
    }
  }
  const { stamp, unread, total, newest } = state;
  document.dispatchEvent(new CustomEvent('letterbox:changed', { detail: { stamp, unread, total, newest } }));
};

// Runs again whenever the core re-renders the toolbar, so the poller starts only once.
const start = () => {
  // The fresh markup is current, and a deferred state waits on nodes that are gone.
  pending = null;
  const marker = document.querySelector(MARKER);
  const url = window.TYPO3?.settings?.ajaxUrls?.letterbox_state;
  if (started || marker === null || typeof url !== 'string') {
    return;
  }
  started = true;
  poll(url, marker.dataset.letterboxStamp, apply);
};

Viewport.Topbar.Toolbar.registerEvent(start);

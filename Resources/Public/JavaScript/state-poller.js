/*
 * This file is part of the "typo3_letterbox" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

const INTERVAL = 5000;
const MAX_INTERVAL = 60000;

const fetchState = async (url, stamp) => {
  const target = new URL(url, window.location.href);
  target.searchParams.set('stamp', stamp);
  const response = await fetch(target, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
  if (response.status === 204) {
    return null;
  }
  // TYPO3 13 redirects an expired session to the login page, which arrives as 200 with HTML.
  if (!response.ok || response.redirected || !(response.headers.get('Content-Type') ?? '').startsWith('application/json')) {
    throw new Error(`State request failed with status ${response.status}`);
  }

  return response.json();
};

/**
 * Asks the letterbox_state route every few seconds while the tab is visible and hands every changed state to onState.
 * refresh() asks at once, for example after the user has read a mail.
 * The URL carries skipSessionUpdate=1, so polling does not keep the backend session alive.
 */
export const poll = (url, initialStamp, onState) => {
  let stamp = initialStamp;
  let delay = INTERVAL;
  let timer = 0;
  let busy = false;
  let again = false;

  const schedule = (ms) => {
    window.clearTimeout(timer);
    timer = document.visibilityState === 'visible' ? window.setTimeout(tick, ms) : 0;
  };

  const tick = async () => {
    // A refresh during a request asks again right after it, that request may predate the change.
    if (busy) {
      again = true;
      return;
    }
    busy = true;
    try {
      const state = await fetchState(url, stamp);
      delay = INTERVAL;
      if (state !== null) {
        onState(state);
        // Only a state that was shown counts as seen, a failing handler gets it again with the next poll.
        stamp = state.stamp;
      }
    } catch {
      delay = Math.min(delay * 2, MAX_INTERVAL);
    } finally {
      busy = false;
      schedule(again ? 0 : delay);
      again = false;
    }
  };

  document.addEventListener('visibilitychange', () => schedule(0));
  schedule(INTERVAL);

  return { refresh: () => schedule(0) };
};

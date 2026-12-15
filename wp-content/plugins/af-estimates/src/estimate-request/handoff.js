/**
 * Front-end script for the short hero card. It has no dependencies, so pages
 * with only the card load a few hundred bytes and nothing in the head.
 */

import { initHandoff } from './view/handoff';

document.querySelectorAll('form[data-af-handoff]').forEach(initHandoff);

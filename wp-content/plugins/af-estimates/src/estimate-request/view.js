/**
 * Front-end script for the estimate request block. Loaded deferred, so the
 * blocks' markup is already parsed when it runs.
 */

import { initEstimateForm } from './view/estimate-form';
import { initHandoff } from './view/handoff';

document
	.querySelectorAll('.af-estimate--full[data-af-config]')
	.forEach(initEstimateForm);
document.querySelectorAll('form[data-af-handoff]').forEach(initHandoff);

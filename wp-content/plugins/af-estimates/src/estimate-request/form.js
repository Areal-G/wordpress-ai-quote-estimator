/**
 * Front-end script and styles for the full estimate form, loaded by render.php
 * only on pages that show the full form. Deferred, so the form's markup is
 * already parsed when it runs.
 */

import { initEstimateForm } from './view/estimate-form';
import './form.scss';

document
	.querySelectorAll('.af-estimate--full[data-af-config]')
	.forEach(initEstimateForm);

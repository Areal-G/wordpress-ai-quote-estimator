import { describe, expect, it } from 'vitest';

import { characterCount, validateRequest } from '../lib/validation';

const RULES = {
	projectTypes: ['kitchen', 'bathroom', 'basement', 'several', 'other'],
	minDescription: 30,
	maxDescription: 2000,
	locale: 'en-US',
};

const VALID = {
	project_type: 'kitchen',
	description:
		'Galley kitchen, about 12 x 10 ft. New cabinets and quartz counters.',
	home_built: '1960-1990',
	start: '3-months',
	zip: '98406',
	finish: 'mid',
	name: 'Jordan Reyes',
	email: 'jordan@example.com',
	phone: '',
	consent: true,
};

const check = (changes) => validateRequest({ ...VALID, ...changes }, RULES);

describe('validateRequest', () => {
	it('accepts a complete request', () => {
		expect(check({})).toEqual({});
	});

	it('asks for every required field when the form is empty', () => {
		expect(Object.keys(validateRequest({}, RULES)).sort()).toEqual(
			[
				'consent',
				'description',
				'email',
				'finish',
				'home_built',
				'name',
				'project_type',
				'start',
				'zip',
			].sort()
		);
	});

	it('rejects a project type the site does not offer', () => {
		expect(check({ project_type: 'roof' })).toHaveProperty('project_type');
	});

	it('needs 30 characters of description after trimming', () => {
		const shortByOne = `  ${'a'.repeat(29)}  `;
		expect(check({ description: shortByOne }).description).toBe(
			"Add a little more: what's changing and roughly how big the room is."
		);
		expect(check({ description: 'a'.repeat(30) })).toEqual({});
	});

	it('allows up to 2,000 characters and says so past that', () => {
		expect(check({ description: 'a'.repeat(2000) })).toEqual({});
		expect(check({ description: 'a'.repeat(2001) }).description).toBe(
			'Keep the description to 2,000 characters or fewer.'
		);
	});

	it('counts characters the way the server does', () => {
		expect(characterCount('🏠🏠')).toBe(2);
	});

	it.each(['before-1960', '1960-1990', 'after-1990', 'unknown'])(
		'accepts home built %s',
		(homeBuilt) => {
			expect(check({ home_built: homeBuilt })).toEqual({});
		}
	);

	it.each(['asap', '3-months', '6-months', 'planning'])(
		'accepts start %s',
		(start) => {
			expect(check({ start })).toEqual({});
		}
	);

	it.each(['budget', 'mid', 'premium'])('accepts finish %s', (finish) => {
		expect(check({ finish })).toEqual({});
	});

	it.each(['9840', '984061', 'ABCDE', '98 406'])(
		'rejects ZIP code "%s"',
		(zip) => {
			expect(check({ zip }).zip).toBe('Enter a 5-digit ZIP code.');
		}
	);

	it('needs a name of 120 characters or fewer', () => {
		expect(check({ name: '   ' }).name).toBe('Enter your name.');
		expect(check({ name: 'a'.repeat(120) })).toEqual({});
		expect(check({ name: 'a'.repeat(121) }).name).toBe(
			'Keep your name to 120 characters or fewer.'
		);
	});

	it.each(['jordan', 'jordan@', 'jordan@example', 'jo rdan@example.com'])(
		'rejects email "%s"',
		(email) => {
			expect(check({ email }).email).toBe(
				'Enter an email address like name@example.com.'
			);
		}
	);

	it('keeps the phone optional and up to 30 characters', () => {
		expect(check({ phone: '(253) 555-0142' })).toEqual({});
		expect(check({ phone: '1'.repeat(31) })).toHaveProperty('phone');
	});

	it('needs the consent box ticked', () => {
		expect(check({ consent: false })).toHaveProperty('consent');
	});
});

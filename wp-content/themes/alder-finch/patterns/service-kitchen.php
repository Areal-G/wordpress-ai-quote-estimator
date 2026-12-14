<?php
/**
 * Title: Kitchen remodels page
 * Slug: alder-finch/service-kitchen
 * Categories: alder-finch
 * Description: The kitchen service page: hero with typical price, three price tiers, timeline, finished kitchens, estimate card and questions.
 * Post Types: page
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$alder_finch_copy = array(
	'service'          => 'kitchen',
	'heading'          => __( 'A kitchen that works the way you cook', 'alder-finch' ),
	'lead'             => __( 'From new fronts and counters to walls moved and everything rewired. You see a price range today, and a fixed price after one visit.', 'alder-finch' ),
	'primary'          => __( 'Price my kitchen', 'alder-finch' ),
	'secondary'        => __( 'Kitchens we’ve built', 'alder-finch' ),
	'image'            => 'counter',
	'image_alt'        => __( 'Long kitchen island with a wood base, a quartz top and pendant lights', 'alder-finch' ),
	'costs_heading'    => __( 'Three levels of kitchen work', 'alder-finch' ),
	'costs_text'       => __( 'Ranges for a typical 120–200 sq ft kitchen in Pierce County, including labour, materials, permits and clean-up.', 'alder-finch' ),
	'steps_heading'    => __( 'From first visit to first dinner', 'alder-finch' ),
	'steps_text'       => __( 'Cabinets take the longest to arrive, so we order them before we take anything out. Your kitchen is out of use only while we build.', 'alder-finch' ),
	'steps'            => array(
		array(
			'label' => __( 'Week 0', 'alder-finch' ),
			'title' => __( 'Site visit.', 'alder-finch' ),
			'text'  => __( 'Measure, photos, a walk through your estimate.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Week 1', 'alder-finch' ),
			'title' => __( 'Fixed price and design.', 'alder-finch' ),
			'text'  => __( 'Drawings, finishes, schedule.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 2–5', 'alder-finch' ),
			'title' => __( 'Order and permits.', 'alder-finch' ),
			'text'  => __( 'You keep using your kitchen.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Weeks 6–13', 'alder-finch' ),
			'title' => __( 'Build.', 'alder-finch' ),
			'text'  => __( 'Strip-out, rough-in, inspection, cabinets, counters, finish.', 'alder-finch' ),
		),
		array(
			'label' => __( 'Handover', 'alder-finch' ),
			'title' => __( 'Walk-through and snag list,', 'alder-finch' ),
			'text'  => __( 'then the 10-year warranty starts.', 'alder-finch' ),
		),
	),
	'work_heading'     => __( 'Kitchens we’ve built', 'alder-finch' ),
	'work'             => array(
		array(
			'image' => 'rustic',
			'alt'   => __( 'Farmhouse kitchen with a wooden island and open shelves', 'alder-finch' ),
			'title' => __( 'Farmhouse, Proctor District', 'alder-finch' ),
			'meta'  => __( 'Remodel · 7 weeks', 'alder-finch' ),
		),
		array(
			'image' => 'marble',
			'alt'   => __( 'White kitchen with a marble island and woven stools', 'alder-finch' ),
			'title' => __( 'Open plan, Gig Harbor', 'alder-finch' ),
			'meta'  => __( 'Full rebuild · 9 weeks', 'alder-finch' ),
		),
		array(
			'image' => 'cabinet',
			'alt'   => __( 'White shaker kitchen with a steel range', 'alder-finch' ),
			'title' => __( 'Shaker white, University Place', 'alder-finch' ),
			'meta'  => __( 'Remodel · 6 weeks', 'alder-finch' ),
		),
	),
	'estimate_eyebrow' => __( 'Price your kitchen', 'alder-finch' ),
	'estimate_heading' => __( 'Your range, line by line, in about a minute', 'alder-finch' ),
	'faq_heading'      => __( 'Kitchen questions', 'alder-finch' ),
	'faq'              => array(
		array(
			'question' => __( 'Can you work with cabinets I’ve already bought?', 'alder-finch' ),
			'answer'   => __( 'Yes. We check them on delivery and the install price drops. The warranty then covers our work, and the maker covers the boxes.', 'alder-finch' ),
		),
		array(
			'question' => __( 'Will I have a kitchen during the work?', 'alder-finch' ),
			'answer'   => __( 'Not for the build weeks, but you will not be without one: we set up a temporary kitchen with a sink, a fridge and power in another room, and keep the build as short as we can by ordering everything first.', 'alder-finch' ),
		),
		array(
			'question' => __( 'What isn’t in the range?', 'alder-finch' ),
			'answer'   => __( 'Appliances you choose yourself, and anything we cannot see until the walls are open, such as rot or old wiring. If we find something, you get a written price before we do any extra work.', 'alder-finch' ),
		),
	),
);

require get_theme_file_path( 'inc/partials/service-page.php' );

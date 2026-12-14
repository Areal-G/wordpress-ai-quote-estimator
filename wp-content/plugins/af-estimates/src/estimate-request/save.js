/**
 * The block is rendered by render.php; only the side column's extra blocks
 * (a photo, for example) are saved in the post.
 */

import { InnerBlocks } from '@wordpress/block-editor';

export default function save() {
	return <InnerBlocks.Content />;
}

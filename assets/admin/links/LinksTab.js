/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	Flex,
	FlexItem,
	Notice,
	SearchControl,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import { useCallback, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import useReport from '../useReport';

const PER_PAGE = 20;

/**
 * Readable label of a target that isn't a published post.
 *
 * @param {string} status Target status from the route: `missing` or a post status.
 * @return {string} Label.
 */
function targetNote( status ) {
	switch ( status ) {
		case 'missing':
			return __(
				'Page not found',
				'goodforge-internal-linking-assistant'
			);
		case 'draft':
		case 'pending':
		case 'future':
			return __(
				'Not published',
				'goodforge-internal-linking-assistant'
			);
		case 'private':
			return __( 'Private', 'goodforge-internal-linking-assistant' );
		case 'trash':
			return __( 'In the trash', 'goodforge-internal-linking-assistant' );
		default:
			return '';
	}
}

/**
 * The link audit list (F4): every internal link, searchable, with a filter for links to missing pages.
 *
 * @param {Object} props      Props.
 * @param {string} props.path REST path of the links route.
 * @return {import('react').ReactElement} Tab content.
 */
export default function LinksTab( { path } ) {
	const [ input, setInput ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ status, setStatus ] = useState( 'all' );
	const [ page, setPage ] = useState( 1 );
	// The callback must be stable: useDebounce cancels the pending call whenever it changes, so an
	// inline function (new on every keystroke) would never search.
	const applySearch = useDebounce(
		useCallback( ( value ) => {
			setSearch( value );
			setPage( 1 );
		}, [] ),
		400
	);
	const { items, total, index, error, isLoading } = useReport( path, {
		search,
		status,
		page,
		per_page: PER_PAGE,
	} );
	const pages = Math.max( 1, Math.ceil( total / PER_PAGE ) );

	return (
		<Card>
			<CardBody>
				<Flex align="flex-end" justify="flex-start" wrap gap={ 4 }>
					<FlexItem>
						<SearchControl
							__nextHasNoMarginBottom
							label={ __(
								'Search links',
								'goodforge-internal-linking-assistant'
							) }
							placeholder={ __(
								'Link words, post title or address',
								'goodforge-internal-linking-assistant'
							) }
							value={ input }
							onChange={ ( value ) => {
								setInput( value );
								applySearch( value );
							} }
						/>
					</FlexItem>
					<FlexItem>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Show',
								'goodforge-internal-linking-assistant'
							) }
							value={ status }
							options={ [
								{
									value: 'all',
									label: __(
										'All internal links',
										'goodforge-internal-linking-assistant'
									),
								},
								{
									value: 'unresolved',
									label: __(
										'Links to a page that doesn’t exist',
										'goodforge-internal-linking-assistant'
									),
								},
							] }
							onChange={ ( value ) => {
								setStatus( value );
								setPage( 1 );
							} }
						/>
					</FlexItem>
				</Flex>

				{ index && index !== 'complete' && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The index isn’t complete, so some links may be missing. Build it on the Index tab.',
							'goodforge-internal-linking-assistant'
						) }
					</Notice>
				) }
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }

				<p>
					{ sprintf(
						/* translators: %d: number of internal links. */
						__(
							'%d internal links',
							'goodforge-internal-linking-assistant'
						),
						total
					) }
				</p>

				{ isLoading ? (
					<Spinner />
				) : (
					<table className="widefat striped goodforge-ila-links">
						<thead>
							<tr>
								<th scope="col">
									{ __(
										'In post',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Link words',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Points to',
										'goodforge-internal-linking-assistant'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ items.length === 0 && (
								<tr>
									<td colSpan={ 3 }>
										{ __(
											'No links match.',
											'goodforge-internal-linking-assistant'
										) }
									</td>
								</tr>
							) }
							{ items.map( ( item ) => {
								const note = targetNote( item.target.status );
								return (
									<tr key={ item.id }>
										<td>
											<a href={ item.source.edit_url }>
												{ item.source.title ||
													__(
														'(no title)',
														'goodforge-internal-linking-assistant'
													) }
											</a>
										</td>
										<td>{ item.anchor }</td>
										<td>
											{ item.target.url ? (
												<a href={ item.target.url }>
													{ item.target.title }
												</a>
											) : (
												item.target.title ||
												item.target.address
											) }
											{ note && (
												<span className="goodforge-ila-links__note">
													{ note }
												</span>
											) }
										</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
				) }

				{ pages > 1 && (
					<Flex
						justify="flex-start"
						gap={ 2 }
						className="goodforge-ila-pages"
					>
						<Button
							variant="secondary"
							size="compact"
							disabled={ page <= 1 || isLoading }
							onClick={ () => setPage( page - 1 ) }
						>
							{ __(
								'Previous',
								'goodforge-internal-linking-assistant'
							) }
						</Button>
						<span>
							{ sprintf(
								/* translators: 1: current page, 2: number of pages. */
								__(
									'Page %1$d of %2$d',
									'goodforge-internal-linking-assistant'
								),
								page,
								pages
							) }
						</span>
						<Button
							variant="secondary"
							size="compact"
							disabled={ page >= pages || isLoading }
							onClick={ () => setPage( page + 1 ) }
						>
							{ __(
								'Next',
								'goodforge-internal-linking-assistant'
							) }
						</Button>
					</Flex>
				) }
			</CardBody>
		</Card>
	);
}

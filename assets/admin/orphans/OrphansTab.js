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
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import useReport from '../useReport';

const PER_PAGE = 20;

/**
 * Orphan and weakly linked pages (F3): filters, the list, and pages.
 *
 * @param {Object}                                props            Props.
 * @param {string}                                props.path       REST path of the orphans route.
 * @param {Array<{value: string, label: string}>} props.postTypes  Indexed post types.
 * @param {Array<{value: number, label: string}>} props.categories Categories with posts.
 * @return {import('react').ReactElement} Tab content.
 */
export default function OrphansTab( { path, postTypes, categories } ) {
	const [ maxInbound, setMaxInbound ] = useState( 0 );
	const [ postType, setPostType ] = useState( '' );
	const [ category, setCategory ] = useState( 0 );
	const [ page, setPage ] = useState( 1 );
	const { items, total, index, error, isLoading } = useReport( path, {
		max_inbound: maxInbound,
		post_type: postType,
		category,
		page,
		per_page: PER_PAGE,
	} );
	const pages = Math.max( 1, Math.ceil( total / PER_PAGE ) );

	/**
	 * Returns a setter that also goes back to the first page.
	 *
	 * @param {(value: string) => void} setter State setter.
	 * @return {(value: string) => void} Change handler.
	 */
	const filter = ( setter ) => ( value ) => {
		setter( value );
		setPage( 1 );
	};

	return (
		<Card>
			<CardBody>
				<Flex align="flex-end" justify="flex-start" wrap gap={ 4 }>
					<FlexItem>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Show',
								'goodforge-internal-linking-assistant'
							) }
							value={ String( maxInbound ) }
							options={ [
								{
									value: '0',
									label: __(
										'Orphans: no posts link here',
										'goodforge-internal-linking-assistant'
									),
								},
								{
									value: '1',
									label: __(
										'Orphans and posts with one link',
										'goodforge-internal-linking-assistant'
									),
								},
							] }
							onChange={ filter( ( value ) =>
								setMaxInbound( Number( value ) )
							) }
						/>
					</FlexItem>
					<FlexItem>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Post type',
								'goodforge-internal-linking-assistant'
							) }
							value={ postType }
							options={ [
								{
									value: '',
									label: __(
										'All',
										'goodforge-internal-linking-assistant'
									),
								},
								...postTypes,
							] }
							onChange={ filter( setPostType ) }
						/>
					</FlexItem>
					{ categories.length > 0 && (
						<FlexItem>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Category',
									'goodforge-internal-linking-assistant'
								) }
								value={ String( category ) }
								options={ [
									{
										value: '0',
										label: __(
											'All',
											'goodforge-internal-linking-assistant'
										),
									},
									...categories.map( ( option ) => ( {
										value: String( option.value ),
										label: option.label,
									} ) ),
								] }
								onChange={ filter( ( value ) =>
									setCategory( Number( value ) )
								) }
							/>
						</FlexItem>
					) }
				</Flex>

				{ index && index !== 'complete' && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The index isn’t complete, so these numbers may be too low. Build it on the Index tab.',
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
						/* translators: %d: number of posts in the report. */
						__(
							'%d posts and pages',
							'goodforge-internal-linking-assistant'
						),
						total
					) }
				</p>

				{ isLoading ? (
					<Spinner />
				) : (
					<table className="widefat striped goodforge-ila-orphans">
						<thead>
							<tr>
								<th scope="col">
									{ __(
										'Title',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Type',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Linked from',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Links out',
										'goodforge-internal-linking-assistant'
									) }
								</th>
								<th scope="col">
									{ __(
										'Published',
										'goodforge-internal-linking-assistant'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ items.length === 0 && (
								<tr>
									<td colSpan={ 5 }>
										{ __(
											'Nothing to show: every post here has links pointing to it.',
											'goodforge-internal-linking-assistant'
										) }
									</td>
								</tr>
							) }
							{ items.map( ( item ) => (
								<tr key={ item.id }>
									<td>
										<a href={ item.edit_url }>
											{ item.title ||
												__(
													'(no title)',
													'goodforge-internal-linking-assistant'
												) }
										</a>
									</td>
									<td>{ item.type }</td>
									<td>{ item.inbound }</td>
									<td>{ item.outbound }</td>
									<td>
										{ dateI18n(
											getSettings().formats.date,
											item.date
										) }
									</td>
								</tr>
							) ) }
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

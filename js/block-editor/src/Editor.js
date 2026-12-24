import {
	BlockBreadcrumb,
	BlockEditorProvider,
	BlockInspector,
	BlockList,
	BlockNavigationDropdown,
	BlockToolbar,
	BlockTools,
	Inserter,
	WritingFlow
} from '@wordpress/block-editor';
import { serialize } from '@wordpress/blocks';
import { Button, Flex } from '@wordpress/components';
import { useStateWithHistory } from '@wordpress/compose';
import { createPortal, useEffect, useReducer, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	drawerRight,
	fullscreen,
	redo as redoIcon,
	undo as undoIcon,
} from '@wordpress/icons';
import { getEditorSettings, getPortalRoot, parseContent } from './functions';

export default function( { textarea } ) {
	const { value, setValue, hasUndo, hasRedo, undo, redo } = useStateWithHistory( { blocks: parseContent( textarea.value ) } );
	const [ isSidebarOpen, toggleSidebar ] = useReducer( state => !state, false );
	const [ isFullscreen, toggleFullscreen ] = useReducer( state => !state, false );

	const isMounted = useRef( false );

	const persistBlocks = blocks => setValue( { blocks } );

	// Undo and redo change the blocks without calling persistBlocks, so sync the textarea here.
	useEffect( () => {
		if ( !isMounted.current ) {
			isMounted.current = true;
			return;
		}

		const content = serialize( value.blocks );
		if ( content !== textarea.value ) {
			textarea.value = content;
			jQuery( textarea ).trigger( 'change' );
		}
	}, [ value.blocks ] );

	const inserterProps = {
		size: 'compact',
		variant: 'primary',
	};

	const settings = JSON.parse( textarea.dataset.settings );
	const editorSettings = getEditorSettings( settings );
	const toolbarPosition = settings.toolbar_position || 'top';

	// Disable body scroll in fullscreen
	useEffect( () => {
		document.body.style.overflow = isFullscreen ? 'hidden' : '';

		return () => {
			document.body.style.overflow = '';
		};
	}, [ isFullscreen ] );

	const editor = (
		<BlockEditorProvider
			value={ value.blocks }
			onChange={ persistBlocks }
			onInput={ persistBlocks }
			settings={ editorSettings }
		>
			<div className="rwmb-block-editor__toolbar">
				<div className="rwmb-block-editor__toolbar-left">
					<Inserter toggleProps={ inserterProps } />
					<Button
						onClick={ undo }
						disabled={ !hasUndo }
						accessibleWhenDisabled
						icon={ undoIcon }
						label={ __( 'Undo', 'meta-box' ) }
						size="compact"
					/>
					<Button
						onClick={ redo }
						disabled={ !hasRedo }
						accessibleWhenDisabled
						icon={ redoIcon }
						label={ __( 'Redo', 'meta-box' ) }
						size="compact"
					/>
					<BlockNavigationDropdown />
					{ toolbarPosition === 'top' && <BlockToolbar hideDragHandle /> }
				</div>

				<div className="rwmb-block-editor__toolbar-right">
					<Button
						icon={ fullscreen }
						aria-pressed={ isFullscreen }
						label={ __( 'Toggle Fullscreen', 'meta-box' ) }
						size="compact"
						onClick={ toggleFullscreen }
					/>
					<Button
						icon={ drawerRight }
						aria-pressed={ isSidebarOpen }
						label={ __( 'Toggle Sidebar', 'meta-box' ) }
						size="compact"
						onClick={ toggleSidebar }
					/>
				</div>
			</div>

			<Flex gap={ 0 } align="stretch" className="rwmb-block-editor__main">
				<div className="rwmb-block-editor__content" style={ { minHeight: settings.height } }>
					<BlockTools>
						<WritingFlow>
							<BlockList />
						</WritingFlow>
					</BlockTools>
				</div>
				{
					isSidebarOpen && (
						<div className="rwmb-block-editor__sidebar">
							<BlockInspector />
						</div>
					)
				}
			</Flex>
			<BlockBreadcrumb />
		</BlockEditorProvider>
	);

	if ( isFullscreen ) {
		return createPortal(
			<div className="rwmb-block-editor__canvas rwmb-block-editor__canvas--fullscreen">
				{ editor }
			</div>,
			getPortalRoot()
		);
	}

	return <div className="rwmb-block-editor__canvas">{ editor }</div>;
}

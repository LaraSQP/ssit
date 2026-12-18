
//------------------------------------------------------------------------------
//
// tooltip.js, a drop-in replacement for the browser's title tooltips
//
// Include it once and every title attribute on the page becomes a styled
// tooltip, including elements added later. No setup is needed
//
// The first time the pointer or keyboard focus reaches an element, its title
// moves to data-tip. That silences the native tooltip, so the two never show
// together. An element with only data-tip works too, and Tip.attach( element,
// text ) sets one from code. Icon-only elements get an aria-label from the
// text, so they keep an accessible name once the title is gone
//
// Everything you may want to change is in CONFIG below. The styles are applied
// to the tooltip through the DOM, never through a style element or attribute,
// so a strict Content-Security-Policy does not block them. They are read the
// first time a tooltip shows, so Tip.config can also be edited from another
// script before that. Colors may be var( --name, fallback ) strings so the
// tooltip follows a page palette when there is one
//
// Left out on purpose: touch support, an arrow and rich HTML content
//
//------------------------------------------------------------------------------
( function ()
{
	'use strict';

	const CONFIG =
	{
		// Timing, in milliseconds
		delay      : 400,	// resting time on an element before its tip shows
		graceDelay : 300,	// right after a tip hides, the next one shows at once

		// Placement
		offset : 0.5,	// em, gap between the element and the tip
		edge   : 4,		// px, space kept free at the viewport edges

		// Size, em units follow the tip's own font size
		fontScale : 0.95,	// tip font size as a share of the page's or target's font size, see pageFont
		maxWidth  : '24em',
		padding   : '0.3em 0.6em',
		radius    : '0.25em',
		border    : '1px',
		pageFont  : true,	// True: follows the page's font (so every tip is the same size), False: follows target's size

		// Colors, matched to the ssit dark palette
		background  : 'var( --control-hi, #1f252d )',
		color       : 'var( --summary, #d3dbe6 )',
		borderColor : 'var( --border-hi, #5b6b80 )',
		shadow      : '0 2px 6px rgba( 0, 0, 0, 0.5 )',
		zIndex      : 1000,
	};

	const BOX_ID = 'TooltipBox';

	let box        = null;
	let current    = null;
	let showTimer  = 0;
	let lastHidden = 0;


	//--------------------------------------------------------------------------
	// Styles the tooltip box from CONFIG. Assigning to element.style is allowed
	// by a strict CSP, unlike a style element or a style attribute
	function ApplyStyle( element )
	{
		Object.assign( element.style,
			{
				position        : 'fixed',
				top             : '0',
				left            : '0',
				zIndex          : String( CONFIG.zIndex ),
				maxWidth        : CONFIG.maxWidth,
				padding         : CONFIG.padding,
				backgroundColor : CONFIG.background,
				color           : CONFIG.color,
				border          : CONFIG.border + ' solid ' + CONFIG.borderColor,
				borderRadius    : CONFIG.radius,
				boxShadow       : CONFIG.shadow,
				fontFamily      : 'inherit',
				lineHeight      : '1.3',
				whiteSpace      : 'pre-line',
				overflowWrap    : 'anywhere',
				pointerEvents   : 'none',
				visibility      : 'hidden',
				opacity         : '0',
				transition      : 'opacity 0.1s',
			} );
	}


	//--------------------------------------------------------------------------
	// Gives an element with no visible text an aria-label, unless it has a name
	function NameIfEmpty( element, text )
	{
		if( ( element.hasAttribute( 'aria-label' ) === false ) && ( element.hasAttribute( 'aria-labelledby' ) === false ) && ( element.textContent.trim() === '' ) )
		{
			element.setAttribute( 'aria-label', text );
		}
	}


	//--------------------------------------------------------------------------
	// Moves an element's title to data-tip and returns the tip text, or an
	// empty string when it has none. An empty title is left alone on purpose,
	// since it is the standard way to switch off a parent's tooltip
	function Adopt( element )
	{
		const title = element.getAttribute( 'title' );

		if( ( title !== null ) && ( title.trim() !== '' ) )
		{
			element.removeAttribute( 'title' );
			element.dataset.tip = title;

			NameIfEmpty( element, title );
		}

		return ( element.dataset.tip === undefined ) ? '' : element.dataset.tip;
	}


	//--------------------------------------------------------------------------
	// The nearest element at or above the node that carries a tip
	function FindTarget( node )
	{
		if( ( node instanceof Element ) === false )
		{
			return null;
		}

		return node.closest( '[title], [data-tip]' );
	}


	//--------------------------------------------------------------------------
	// Builds the one shared tooltip element the first time it is needed
	function GetBox()
	{
		if( box === null )
		{
			box = document.createElement( 'div' );

			box.id = BOX_ID;

			box.setAttribute( 'role', 'tooltip' );

			ApplyStyle( box );

			document.body.appendChild( box );
		}

		return box;
	}


	//--------------------------------------------------------------------------
	// Centers the tip above the element, flips it below when there is no room
	// above, and keeps it inside the viewport sideways
	function Place( target )
	{
		const rect   = target.getBoundingClientRect();
		const width  = box.offsetWidth;
		const height = box.offsetHeight;
		const viewW  = document.documentElement.clientWidth;
		const gap    = CONFIG.offset * parseFloat( getComputedStyle( box ).fontSize );

		let top  = rect.top - height - gap;
		let left = rect.left + ( ( rect.width - width ) / 2 );

		if( top < CONFIG.edge )
		{
			top = rect.bottom + gap;
		}

		left = Math.max( CONFIG.edge, Math.min( left, viewW - width - CONFIG.edge ) );

		box.style.left = Math.round( left ) + 'px';
		box.style.top  = Math.round( top ) + 'px';
	}


	//--------------------------------------------------------------------------
	// Shows the tip for the element, unless it is gone or the pointer moved on
	function Show( target )
	{
		if( ( current !== target ) || ( target.isConnected === false ) )
		{
			return;
		}

		const tip = GetBox();

		tip.textContent = target.dataset.tip;

		// The size comes from the page, so every tip matches, or from the target
		const source = ( CONFIG.pageFont === true ) ? document.body : target;

		tip.style.fontSize = ( parseFloat( getComputedStyle( source ).fontSize ) * CONFIG.fontScale ) + 'px';

		// Position first, while it is still invisible but already measurable
		Place( target );

		tip.style.visibility = 'visible';
		tip.style.opacity    = '1';

		target.setAttribute( 'aria-describedby', BOX_ID );
	}


	//--------------------------------------------------------------------------
	// Hides the tip and cancels one that is still waiting to appear
	function Hide()
	{
		clearTimeout( showTimer );

		if( current === null )
		{
			return;
		}

		if( ( box !== null ) && ( box.style.visibility === 'visible' ) )
		{
			box.style.visibility = 'hidden';
			box.style.opacity    = '0';

			lastHidden = Date.now();
		}

		current.removeAttribute( 'aria-describedby' );
		current = null;
	}


	//--------------------------------------------------------------------------
	// Starts the countdown for an element, or does nothing when it has no tip
	function Arm( target )
	{
		if( ( target === current ) || ( target === null ) )
		{
			return;
		}

		Hide();

		if( Adopt( target ) === '' )
		{
			return;
		}

		current = target;

		const delay = ( ( Date.now() - lastHidden ) < CONFIG.graceDelay ) ? 0 : CONFIG.delay;

		showTimer = setTimeout( Show, delay, target );
	}


	//--------------------------------------------------------------------------
	// Sets a tip on an element from code
	function Attach( element, text )
	{
		element.removeAttribute( 'title' );
		element.dataset.tip = text;

		NameIfEmpty( element, text );
	}


	//--------------------------------------------------------------------------
	// The pointer reached an element, touch has no hover so it is skipped
	document.addEventListener( 'pointerover', function ( event )
	{
		if( event.pointerType === 'touch' )
		{
			return;
		}

		const target = FindTarget( event.target );

		// Adopt right away, so the native tooltip never gets its turn
		if( target !== null )
		{
			Adopt( target );
		}

		Arm( target );
	} );

	// The pointer left, but moving between children of the same element is not leaving
	document.addEventListener( 'pointerout', function ( event )
	{
		if( ( current !== null ) && ( ( event.relatedTarget === null ) || ( current.contains( event.relatedTarget ) === false ) ) )
		{
			Hide();
		}
	} );

	// Keyboard focus shows the tip too, but the focus a mouse click gives does not
	document.addEventListener( 'focusin', function ( event )
	{
		const target = FindTarget( event.target );

		if( ( target !== null ) && ( event.target.matches( ':focus-visible' ) === true ) )
		{
			Arm( target );
		}
	} );

	document.addEventListener( 'focusout', Hide );

	// Escape dismisses it without moving focus
	document.addEventListener( 'keydown', function ( event )
	{
		if( event.key === 'Escape' )
		{
			Hide();
		}
	} );

	document.addEventListener( 'pointerdown', Hide );

	// Scroll does not bubble, so listen in the capture phase to catch inner scrollers
	document.addEventListener( 'scroll', Hide, true );

	window.addEventListener( 'resize', Hide );
	window.addEventListener( 'blur', Hide );

	// A script may set a title again, which would bring the native tooltip back
	const titleWatcher = new MutationObserver( ( records ) =>
	{
		for( const record of records )
		{
			if( record.target.dataset.tip !== undefined )
			{
				Adopt( record.target );
			}
		}
	} );

	titleWatcher.observe( document.documentElement, { subtree: true, attributes: true, attributeFilter: [ 'title' ] } );

	// The small public surface, for other scripts
	window.Tip = { attach: Attach, config: CONFIG };
} )();

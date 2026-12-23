//------------------------------------------------------------------------------
//
// ssit page behavior
//
// The page has no inline scripts or handlers (the Content-Security-Policy
// forbids them). Elements say what they do through data attributes, and the
// listeners below act on them:
//
//   data-toggle="Id"          shows or hides the element with that id
//   Esc                       closes the open New task, Attributes or Search panel
//   data-focus="name"         ...then focuses its field with that name
//   data-action="name"        posts that action in the background, with the element's other data-* values
//   data-confirm="text"       ...after the user confirms
//   data-href="url"           goes to that url
//   data-import="Id"          opens the file picker with that id
//   data-copy                 copies the row's summary to the clipboard
//   data-list / data-list-op  edits the types and categories lists
//   tr data-task              opens or closes that task's edit form
//
//------------------------------------------------------------------------------
'use strict';

document.addEventListener( 'DOMContentLoaded', function()
						   {
							   document.addEventListener( 'click',   OnClick );
							   document.addEventListener( 'keydown', OnKeyDown );
							   document.addEventListener( 'submit',  OnSubmit );
							   window.addEventListener( 'beforeunload', OnBeforeUnload );

							   BindPage();
						   } );


//------------------------------------------------------------------------------
// Binds the parts of the page that carry their own listeners
// Runs on load, and again each time a swap replaces the page body
function BindPage()
{
	// Picking a project makes it current
	const projects = document.getElementById( 'ProjectSelect' );

	if( projects !== null )
	{
		InitDropdown( projects, function( value )
					  {
						  if( value !== projects.dataset.current )
						  {
							  Post( 'selectProject', { id: value } );
						  }
					  } );
	}

	// Picking an archived project unarchives it, after a confirm
	const archived = document.getElementById( 'ArchivedSelect' );

	if( archived !== null )
	{
		InitDropdown( archived, function( value )
					  {
						  if( confirm( 'The project will be unarchived and opened.\n\nAre you sure?' ) === true )
						  {
							  Post( 'unarchiveProject', { id: value } );
						  }
					  } );
	}

	// Choosing a backup file imports it, after a confirm
	const importFile = document.getElementById( 'ImportFile' );

	if( importFile !== null )
	{
		importFile.addEventListener( 'change',
									 function()
									 {
										 if( ( importFile.files.length > 0 )
											 && ( confirm( 'All current data will be replaced with the backup.\n\nAre you sure?' ) === true ) )
										 {
											 importFile.form.submit();
										 }

										 importFile.value = '';
									 } );
	}

	// Remember each list as the server has it, to tell later whether it was edited
	document.querySelectorAll( 'form[data-list-form] select' ).forEach(
		function( list )
		{
			list.dataset.original = ListValues( list );
		} );
}


//------------------------------------------------------------------------------
// A dropdown whose list has a name column and a right-aligned count column
// (a native select cannot align columns). Focus stays on the button, and the
// highlighted item is announced through aria-activedescendant. Calls OnPick
// with the picked item's value
function InitDropdown( root, OnPick )
{
	const button = root.querySelector( 'button' );
	const list   = root.querySelector( 'ul' );
	const items  = Array.from( list.children );

	let active = 0;

	items.forEach( function( item, index )
				   {
					   item.id = root.id + 'Item' + index;

					   item.addEventListener( 'mouseover', function()
											  {
												  Highlight( index );
											  } );

					   item.addEventListener( 'click', function()
											  {
												  Pick( index );
											  } );
				   } );

	function IsOpen()
	{
		return ( list.hidden === false );
	}

	function Highlight( index )
	{
		active = Math.min( Math.max( index, 0 ), items.length - 1 );

		items.forEach( function( item, i )
					   {
						   item.classList.toggle( 'active', i === active );
					   } );

		button.setAttribute( 'aria-activedescendant', items[ active ].id );
		items[ active ].scrollIntoView( { block: 'nearest' } );
	}

	function Open()
	{
		list.hidden = false;

		button.setAttribute( 'aria-expanded', 'true' );

		// Start on the current project, if it is in this list
		items.forEach( function( item )
					   {
						   item.setAttribute( 'aria-selected', ( item.dataset.value === root.dataset.current ) ? 'true' : 'false' );
					   } );

		Highlight( items.findIndex( ( item ) => ( item.dataset.value === root.dataset.current ) ) );
	}

	function Close()
	{
		list.hidden = true;

		button.setAttribute( 'aria-expanded', 'false' );
		button.removeAttribute( 'aria-activedescendant' );
	}

	function Pick( index )
	{
		Close();
		OnPick( items[ index ].dataset.value );
	}

	// A click with detail 0 comes from Enter or Space, so it picks the highlighted item
	button.addEventListener( 'click', function( event )
							 {
								 if( ( IsOpen() === true ) && ( event.detail === 0 ) )
								 {
									 Pick( active );
								 }
								 else if( IsOpen() === true )
								 {
									 Close();
								 }
								 else
								 {
									 Open();
								 }
							 } );

	button.addEventListener( 'keydown', function( event )
							 {
								 const moves = { ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: items.length - 1 };

								 if( ( event.key === 'Escape' ) || ( event.key === 'Tab' ) )
								 {
									 Close();
								 }
								 else if( moves[ event.key ] !== undefined )
								 {
									 event.preventDefault();

									 if( IsOpen() === false )
									 {
										 Open();
									 }
									 else
									 {
										 Highlight( moves[ event.key ] );
									 }
								 }
							 } );

	// A click anywhere else closes the list
	// The listener removes itself once a page swap has replaced this dropdown
	function OnOutsideClick( event )
	{
		if( root.isConnected === false )
		{
			document.removeEventListener( 'click', OnOutsideClick );
		}
		else if( root.contains( event.target ) === false )
		{
			Close();
		}
	}

	document.addEventListener( 'click', OnOutsideClick );
}


//------------------------------------------------------------------------------
// One listener for every click on the page
function OnClick( event )
{
	// The closest marked element wins, so a button inside a task row
	// never also opens that row's edit form
	const target = event.target.closest( '[data-toggle], [data-action], [data-href], [data-import], [data-copy], [data-list-op], tr[data-task]' );

	if( ( target === null ) || ( target.disabled === true ) )
	{
		return;
	}

	if( target.dataset.toggle !== undefined )
	{
		Toggle( target.dataset.toggle, target.dataset.focus );
	}
	else if( target.dataset.action !== undefined )
	{
		if( ( target.dataset.confirm === undefined ) || ( confirm( target.dataset.confirm ) === true ) )
		{
			Post( target.dataset.action, target.dataset );
		}
	}
	else if( target.dataset.href !== undefined )
	{
		location.href = target.dataset.href;
	}
	else if( target.dataset.import !== undefined )
	{
		document.getElementById( target.dataset.import ).click();
	}
	else if( target.dataset.copy !== undefined )
	{
		CopySummary( target );
	}
	else if( target.dataset.listOp !== undefined )
	{
		EditList( target.dataset.list, target.dataset.listOp );
	}
	else
	{
		EditTask( target );
	}
}


//------------------------------------------------------------------------------
// Enter in a list's text box adds its text to the list instead of submitting,
// and Esc closes the open New task, Attributes or Search panel
function OnKeyDown( event )
{
	const box = event.target;

	if( ( event.key === 'Enter' ) && ( box.matches( 'input[type="text"][data-list]' ) === true ) )
	{
		event.preventDefault();

		AddToList( box.dataset.list, box );
	}
	else if( event.key === 'Escape' )
	{
		// A dropdown handles its own Esc (it closes its list), so the panels stay as they are
		if( ( event.defaultPrevented === true ) || ( box.closest( '.dropdown' ) !== null ) )
		{
			return;
		}

		ClosePanels();
	}
}


//------------------------------------------------------------------------------
// Closes every panel that is open, through the same Toggle the buttons use
function ClosePanels()
{
	const ids = [ 'NewTask', 'Attributes', 'SearchTasks' ];

	ids.forEach( function( id )
				 {
					 const panel = document.getElementById( id );

					 if( ( panel !== null ) && ( getComputedStyle( panel ).display !== 'none' ) )
					 {
						 Toggle( id );
					 }
				 } );
}


//------------------------------------------------------------------------------
// A types or categories form sends its whole list, in order
function OnSubmit( event )
{
	const form   = event.target;
	const listId = form.dataset.listForm;

	// Committing one list must not silently drop edits in the other
	if( ConfirmDiscard( listId ) === false )
	{
		event.preventDefault();
		return;
	}

	if( listId !== undefined )
	{
		const list = document.getElementById( listId );

		list.multiple = true;

		for( let i = 0; i < list.options.length; i++ )
		{
			list.options[ i ].selected = true;
		}
	}

	// Sent in the background, so the page does not reload
	event.preventDefault();

	Send( new URLSearchParams( new FormData( form ) ) );
}

//------------------------------------------------------------------------------
// The values of a types or categories list, in order, as one string
function ListValues( list )
{
	return JSON.stringify( Array.from( list.options, ( option ) => option.value ) );
}

// The lists whose edits are not committed yet, leaving out the one being committed
function PendingLists( exceptId )
{
	const names = [];

	document.querySelectorAll( 'form[data-list-form] select' ).forEach( function( list )
																		{
																			if( ( list.id !== exceptId ) && ( ListValues( list ) !== list.dataset.original ) )
																			{
																				names.push( list.id );
																			}
																		} );

	return names;
}

// Asks before an action that replaces the page would drop uncommitted list edits
function ConfirmDiscard( exceptId )
{
	const names = PendingLists( exceptId );

	if( names.length === 0 )
	{
		return true;
	}

	return confirm( 'Uncommitted changes in ' + names.join( ' and ' ) + ' will be lost.\n\nContinue?' );
}

// Warns before the browser leaves the page (reload, close, other address) with uncommitted list edits
// Reload() lifts the warning, since ConfirmDiscard has already asked
let allowUnload = false;

function OnBeforeUnload( event )
{
	if( ( allowUnload === false ) && ( PendingLists( null ).length > 0 ) )
	{
		event.preventDefault();

		// Older browsers need a value here to show their prompt
		event.returnValue = '';
	}
}

function Reload()
{
	allowUnload = true;

	location.reload();
}

//------------------------------------------------------------------------------
// Posts an action with the session's token
function Post( action, values )
{
	if( ConfirmDiscard( null ) === false )
	{
		return;
	}

	const data = new URLSearchParams();

	data.append( 'csrf',   document.querySelector( 'meta[name="csrf"]' ).content );
	data.append( 'action', action );

	for( const name in values )
	{
		// The behavior attributes are not data for the server
		if( name !== 'action' && name !== 'confirm' )
		{
			data.append( name, values[ name ] );
		}
	}

	Send( data );
}

//------------------------------------------------------------------------------
// Sends the request in the background and swaps in the page the server answers
// with (the server redirects every action to the page). A request still in
// flight ignores further clicks. Anything unexpected reloads the page instead,
// which shows the true state, and covers an expired session and a logout
let sending = false;

async function Send( data )
{
	if( sending === true )
	{
		return;
	}

	sending = true;

	try
	{
		const response = await fetch( 'index.php', { method: 'POST', body: data } );
		const next     = new DOMParser().parseFromString( await response.text(), 'text/html' );

		// Only the tracker page has the toolbar, the login page does not
		if( ( response.ok === false ) || ( next.querySelector( '.toolbar' ) === null ) )
		{
			Reload();
			return;
		}

		document.title = next.title;

		document.querySelector( 'meta[name="csrf"]' ).content = next.querySelector( 'meta[name="csrf"]' ).content;
		document.body.replaceWith( document.adoptNode( next.body ) );

		BindPage();
	}
	catch( error )
	{
		// The request may or may not have arrived, so show what the server has
		Reload();
	}
	finally
	{
		sending = false;
	}
}

//------------------------------------------------------------------------------
// Shows or hides a panel or form, focusing one of its fields when shown
function Toggle( elementId, focusName )
{
	const element = document.getElementById( elementId );
	const hidden  = ( getComputedStyle( element ).display === 'none' );

	element.style.display = ( hidden === true ) ? 'block' : 'none';

	if( ( hidden === true ) && ( focusName !== undefined ) )
	{
		const field = element.querySelector( '[name="' + focusName + '"]' );

		if( field !== null )
		{
			field.focus();
		}
	}
}


//------------------------------------------------------------------------------
// Opens a copy of the new task form under the row, filled with the task,
// or closes it if it is already open
function EditTask( row )
{
	const next = row.nextElementSibling;

	if( ( next !== null ) && ( next.dataset.editOf === row.dataset.task ) )
	{
		next.remove();
		row.classList.remove( 'editing' );
		return;
	}

	const form = document.querySelector( '#NewTask form' ).cloneNode( true );

	// textContent gives the plain text, as stored
	form.elements.taskId.value      = row.dataset.task;
	form.elements.summary.value     = row.querySelector( '.summary' ).textContent;
	form.elements.description.value = row.querySelector( '.description' ).textContent;
	form.elements.category.value    = row.dataset.category;
	form.elements.type.value        = row.dataset.type;
	form.elements.status.value      = row.dataset.status;
	form.elements.category.size     = 11;

	const wrapper = document.createElement( 'div' );

	wrapper.className     = 'editTask';
	wrapper.style.display = 'block';
	wrapper.appendChild( form );

	const editRow = row.parentNode.insertBefore( document.createElement( 'tr' ), row.nextSibling );
	const cell    = editRow.insertCell( 0 );

	editRow.dataset.editOf = row.dataset.task;
	cell.colSpan           = 8;

	cell.appendChild( wrapper );
	row.classList.add( 'editing' );

	form.elements.summary.focus();
}


//------------------------------------------------------------------------------
// Copies the row's summary and shows a check mark for a moment
function CopySummary( button )
{
	const row  = button.closest( 'tr' );
	const icon = button.querySelector( '.codicon' );

	navigator.clipboard.writeText( row.querySelector( '.summary' ).textContent ).then( function()
																					   {
																						   icon.classList.replace( 'codicon-copy', 'codicon-check' );

																						   setTimeout( function()
																									   {
																										   icon.classList.replace( 'codicon-check', 'codicon-copy' );
																									   }, 1000 );
																					   } );
}


//------------------------------------------------------------------------------
// Types and categories lists: up, down, remove, and add from the text box
function EditList( listId, operation )
{
	const list  = document.getElementById( listId );
	const index = list.selectedIndex;

	if( index < 0 )
	{
		return;
	}

	const option = list.options[ index ];

	if( ( operation === 'up' ) && ( index > 0 ) )
	{
		list.insertBefore( option, list.options[ index - 1 ] );
	}
	else if( ( operation === 'down' ) && ( index < ( list.options.length - 1 ) ) )
	{
		list.insertBefore( option, list.options[ index + 1 ].nextSibling );
	}
	else if( operation === 'remove' )
	{
		option.remove();

		list.selectedIndex = Math.min( index, list.options.length - 1 );
	}
}

function AddToList( listId, box )
{
	const list = document.getElementById( listId );
	const text = box.value.trim();

	if( text === '' )
	{
		return;
	}

	for( let i = 0; i < list.options.length; i++ )
	{
		if( list.options[ i ].value === text )
		{
			return;
		}
	}

	list.options.add( new Option( text, text ) );
	list.selectedIndex = list.options.length - 1;
	box.value          = '';
}

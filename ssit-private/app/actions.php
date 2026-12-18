<?php
//------------------------------------------------------------------------------
//
// Actions: everything a POST can change
//
// RunAction returns '' on success or a message for the user. main.php wraps
// each call in a transaction.
//
//------------------------------------------------------------------------------

// Columns a task list can be sorted by
const SORT_COLUMNS = array( 'id' => 'taskId', 'category' => 'category', 'summary' => 'summary', 'type' => 'type', 'modified' => 'modified', 'status' => 'status' );

//------------------------------------------------------------------------------
function RunAction( PDO $db, string $action, array $post, array $files ): string
{
	$project = CurrentProject( $db );

	// Actions that work without a current project
	switch( $action )
	{
		case 'newProject':
			return NewProject( $db, PostText( $post, 'name', 32 ) );

		case 'unarchiveProject':
			return UnarchiveProject( $db, PostInt( $post, 'id' ) );

		case 'import':
			return ImportData( $db, $files[ 'backup' ] ?? null );
	}

	// Everything else needs one
	if( $project === null )
	{
		return 'Create or unarchive a project first.';
	}

	$projectId = (int) $project[ 'id' ];

	switch( $action )
	{
		case 'saveTask':
			return SaveTask( $db, $projectId, $post );

		case 'toggleStatus':
			Execute( $db, "UPDATE tasks SET status = IF(status = 'opened', 'closed', 'opened') WHERE projectId = ? AND taskId = ?", array( $projectId, PostInt( $post, 'taskId' ) ) );
			ShowChangedFirst( $db, $projectId );
			return '';

		case 'deleteTask':
			Execute( $db, 'DELETE FROM tasks WHERE projectId = ? AND taskId = ?', array( $projectId, PostInt( $post, 'taskId' ) ) );
			return '';

		case 'selectProject':
			return SelectProject( $db, PostInt( $post, 'id' ) );

		case 'renameProject':
			return RenameProject( $db, $projectId, PostText( $post, 'name', 32 ) );

		case 'archiveProject':
			Execute( $db, 'UPDATE projects SET archived = 1, `current` = 0 WHERE id = ?', array( $projectId ) );
			EnsureCurrentProject( $db );
			return '';

		case 'deleteProject':
			// Tasks and categories go with it through the foreign keys
			Execute( $db, 'DELETE FROM projects WHERE id = ?', array( $projectId ) );
			EnsureCurrentProject( $db );
			return '';

		case 'saveTypes':
			SaveList( $db, 'types', null, PostList( $post, 'items' ) );
			return '';

		case 'saveCategories':
			SaveList( $db, 'categories', $projectId, PostList( $post, 'items' ) );
			return '';

		case 'sort':
			return SortBy( $db, $project, PostText( $post, 'column', 16 ) );

		case 'page':
			Execute( $db, 'UPDATE projects SET currentPage = ? WHERE id = ?', array( max( 1, PostInt( $post, 'page' ) ), $projectId ) );
			return '';

		case 'search':
			$_SESSION[ 'search' ] = array( 'terms' => PostText( $post, 'terms', 256 ), 'all' => ( PostText( $post, 'mode', 3 ) === 'all' ) );
			Execute( $db, 'UPDATE projects SET currentPage = 1 WHERE id = ?', array( $projectId ) );
			return '';

		case 'showAll':
			unset( $_SESSION[ 'search' ] );
			return '';
	}

	return 'Unknown action.';
}

//------------------------------------------------------------------------------
// Tasks

// Creates a task (taskId -1) or saves the edit of an existing one
function SaveTask( PDO $db, int $projectId, array $post ): string
{
	$taskId      = PostInt( $post, 'taskId' );
	$category    = PostText( $post, 'category', 32 );
	$summary     = PostText( $post, 'summary', 128 );
	$description = PostText( $post, 'description', 1024, false );
	$type        = PostText( $post, 'type', 32 );
	$status      = PostText( $post, 'status', 32 );

	if( $summary === '' )
	{
		return 'A task needs a summary.';
	}

	// Category, type and status must come from their lists (an empty list allows an empty value)
	$categories = ListNames( $db, 'categories', $projectId );
	$types      = ListNames( $db, 'types' );
	$statuses   = ListNames( $db, 'statuses' );

	if( ( in_array( $category, $categories, true ) === false ) && ( ( $category !== '' ) || ( count( $categories ) > 0 ) ) )
	{
		return 'Unknown category.';
	}

	if( ( in_array( $type, $types, true ) === false ) && ( ( $type !== '' ) || ( count( $types ) > 0 ) ) )
	{
		return 'Unknown type.';
	}

	if( in_array( $status, $statuses, true ) === false )
	{
		return 'Unknown status.';
	}

	if( $taskId === -1 )
	{
		// The next task number is picked in the same statement that inserts it
		Execute( $db, 'INSERT INTO tasks (taskId, projectId, category, summary, description, type, status)'
		 . ' SELECT COALESCE(MAX(taskId), 0) + 1, ?, ?, ?, ?, ?, ? FROM tasks WHERE projectId = ?',
		 array( $projectId, $category, $summary, $description, $type, $status, $projectId ) );

		ShowChangedFirst( $db, $projectId );
	}
	elseif( Execute( $db, 'UPDATE tasks SET category = ?, summary = ?, description = ?, type = ?, status = ? WHERE projectId = ? AND taskId = ?',
		 array( $category, $summary, $description, $type, $status, $projectId, $taskId ) ) > 0 )
	{
		// Only a real change counts, and it also moves modified to now
		ShowChangedFirst( $db, $projectId );
	}

	return '';
}

// Sorts by status, newest first, so a new or changed task shows at the top
// of the first page (opened sorts above closed, then modified decides)
function ShowChangedFirst( PDO $db, int $projectId ): void
{
	Execute( $db, "UPDATE projects SET sortBy = 'status', sortAscending = 0, currentPage = 1 WHERE id = ?", array( $projectId ) );
}

// Clicking the sorted column flips the direction, another column switches to it
function SortBy( PDO $db, array $project, string $column ): string
{
	$column = strtolower( $column );

	if( isset( SORT_COLUMNS[ $column ] ) === false )
	{
		return 'Unknown column.';
	}

	if( $column === $project[ 'sortBy' ] )
	{
		Execute( $db, 'UPDATE projects SET sortAscending = 1 - sortAscending WHERE id = ?', array( $project[ 'id' ] ) );
	}
	else
	{
		Execute( $db, 'UPDATE projects SET sortBy = ? WHERE id = ?', array( $column, $project[ 'id' ] ) );
	}

	return '';
}

//------------------------------------------------------------------------------
// Projects

// The current project, or null when no unarchived project exists
function CurrentProject( PDO $db ): ?array
{
	$rows = FetchAllRows( $db, 'SELECT * FROM projects WHERE `current` = 1 AND archived = 0 LIMIT 1' );

	return $rows[ 0 ] ?? null;
}

// Makes the top project of the dropdown current when none is
function EnsureCurrentProject( PDO $db ): void
{
	if( CurrentProject( $db ) === null )
	{
		Execute( $db, 'UPDATE projects SET `current` = 0' );
		Execute( $db, 'UPDATE projects SET `current` = 1 WHERE archived = 0 ORDER BY id DESC LIMIT 1' );
	}
}

// Makes the given project current, leaving the old one on its first page
function MakeCurrent( PDO $db, int $id ): void
{
	Execute( $db, 'UPDATE projects SET `current` = 0, currentPage = 1 WHERE `current` = 1' );
	Execute( $db, 'UPDATE projects SET `current` = 1 WHERE id = ?', array( $id ) );

	unset( $_SESSION[ 'search' ] );
}

function NewProject( PDO $db, string $name ): string
{
	$error = CheckProjectName( $db, $name, 0 );

	if( $error !== '' )
	{
		return $error;
	}

	Execute( $db, 'INSERT INTO projects (name) VALUES (?)', array( $name ) );

	$id = (int) $db->lastInsertId();

	// Every new project starts with one category, as before
	Execute( $db, "INSERT INTO categories (projectId, name, displayOrder) VALUES (?, 'general', 0)", array( $id ) );

	MakeCurrent( $db, $id );

	return '';
}

function RenameProject( PDO $db, int $projectId, string $name ): string
{
	$error = CheckProjectName( $db, $name, $projectId );

	if( $error === '' )
	{
		Execute( $db, 'UPDATE projects SET name = ? WHERE id = ?', array( $name, $projectId ) );
	}

	return $error;
}

// Names are required and unique across active and archived projects
function CheckProjectName( PDO $db, string $name, int $ownId ): string
{
	if( $name === '' )
	{
		return 'A project needs a name.';
	}

	if( (int) FetchValue( $db, 'SELECT COUNT(*) FROM projects WHERE name = ? AND id <> ?', array( $name, $ownId ) ) > 0 )
	{
		return 'A project with that name already exists.';
	}

	return '';
}

function SelectProject( PDO $db, int $id ): string
{
	if( (int) FetchValue( $db, 'SELECT COUNT(*) FROM projects WHERE id = ? AND archived = 0', array( $id ) ) === 0 )
	{
		return 'Unknown project.';
	}

	MakeCurrent( $db, $id );

	return '';
}

function UnarchiveProject( PDO $db, int $id ): string
{
	if( Execute( $db, 'UPDATE projects SET archived = 0 WHERE id = ? AND archived = 1', array( $id ) ) === 0 )
	{
		return 'Unknown archived project.';
	}

	MakeCurrent( $db, $id );

	return '';
}

//------------------------------------------------------------------------------
// Types and categories

// Replaces a whole list with the submitted names, in the submitted order
// $projectId is null for the global types
function SaveList( PDO $db, string $table, ?int $projectId, array $names ): void
{
	if( $projectId === null )
	{
		Execute( $db, "DELETE FROM `{$table}`" );
	}
	else
	{
		Execute( $db, "DELETE FROM `{$table}` WHERE projectId = ?", array( $projectId ) );
	}

	$order = 0;

	foreach( array_unique( $names ) as $name )
	{
		if( $projectId === null )
		{
			Execute( $db, "INSERT INTO `{$table}` (name, displayOrder) VALUES (?, ?)", array( $name, $order++ ) );
		}
		else
		{
			Execute( $db, "INSERT INTO `{$table}` (projectId, name, displayOrder) VALUES (?, ?, ?)", array( $projectId, $name, $order++ ) );
		}
	}
}

// Names of a list in display order ($table is always one of ours, never user input)
function ListNames( PDO $db, string $table, ?int $projectId = null ): array
{
	$where = ( $projectId === null ) ? '' : ' WHERE projectId = ' . $projectId;

	return array_column( FetchAllRows( $db, "SELECT name FROM `{$table}`{$where} ORDER BY displayOrder, id" ), 'name' );
}

//------------------------------------------------------------------------------
// Input helpers: every value from a form passes through one of these

// A single line of text (or multiline with $singleLine false), valid UTF-8,
// trimmed and cut to $max characters
function PostText( array $post, string $key, int $max, bool $singleLine = true ): string
{
	$value = $post[ $key ] ?? '';

	if( is_string( $value ) === false )
	{
		return '';
	}

	$value = mb_scrub( $value, 'UTF-8' );
	$value = ( $singleLine === true ) ? trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value ) ) : rtrim( str_replace( "\r\n", "\n", $value ) );

	return mb_substr( $value, 0, $max );
}

function PostInt( array $post, string $key ): int
{
	$value = $post[ $key ] ?? '';

	return ( ( is_string( $value ) === true ) && ( preg_match( '/^-?\d{1,9}$/', $value ) === 1 ) ) ? (int) $value : 0;
}

// A list of names, each cleaned like PostText, empty ones dropped
function PostList( array $post, string $key ): array
{
	$list = array();

	foreach( (array) ( $post[ $key ] ?? array() ) as $value )
	{
		$name = PostText( array( 'v' => $value ), 'v', 32 );

		if( $name !== '' )
		{
			$list[] = $name;
		}
	}

	return $list;
}

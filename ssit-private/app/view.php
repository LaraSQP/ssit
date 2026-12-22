<?php
//------------------------------------------------------------------------------
//
// Pages: the tracker, the login page and the fatal error page
//
// TinyButStrong escapes every field for HTML unless a template says otherwise,
// and the templates never do.
//
//------------------------------------------------------------------------------
require_once SSIT_PRIVATE . '/tbs/tbs_class.php';
require_once SSIT_PRIVATE . '/tbs/plugins/tbs_plugin_html.php';
require_once SSIT_PRIVATE . '/tbs/plugins/tbs_plugin_navbar.php';

//------------------------------------------------------------------------------
function ShowPage( PDO $db, array $config, string $error ): void
{
	EnsureCurrentProject( $db );

	$project  = CurrentProject( $db );

	// Each project comes with its number of open and closed tasks, shown in the dropdowns
	$countSql = 'SELECT p.id, p.name,'
		. " COALESCE( SUM( t.status = 'opened' ), 0 ) AS openCount,"
		. " COALESCE( SUM( t.status = 'closed' ), 0 ) AS closedCount"
		. ' FROM projects p LEFT JOIN tasks t ON t.projectId = p.id'
		. ' WHERE p.archived = %d GROUP BY p.id, p.name ORDER BY %s';

	$projects = FetchAllRows( $db, sprintf( $countSql, 0, 'p.id DESC' ) );
	$archived = FetchAllRows( $db, sprintf( $countSql, 1, 'p.name' ) );

	$types    = NameRows( ListNames( $db, 'types' ) );
	$statuses = NameRows( ListNames( $db, 'statuses' ) );
	$search   = $_SESSION[ 'search' ] ?? array( 'terms' => '', 'all' => false );

	$categories = array();
	$tasks      = array();
	$totalTasks = 0;
	$pageNumber = 1;
	$perPage    = max( 1, (int) $config[ 'tasksPerPage' ] );

	if( $project !== null )
	{
		$categories = NameRows( ListNames( $db, 'categories', (int) $project[ 'id' ] ) );

		// Search terms become LIKE patterns, with LIKE's own wildcards escaped
		$where  = 'projectId = ?';
		$params = array( $project[ 'id' ] );
		$likes  = array();

		foreach( explode( ',', $search[ 'terms' ] ) as $term )
		{
			$term = trim( $term );

			if( $term !== '' )
			{
				$likes[]  = 'summary LIKE ?';
				$params[] = '%' . addcslashes( $term, '%_\\' ) . '%';
			}
		}

		if( count( $likes ) > 0 )
		{
			$where .= ' AND (' . implode( ( $search[ 'all' ] === true ) ? ' AND ' : ' OR ', $likes ) . ')';
		}

		// The count uses the same filter, so paging matches what is shown
		$totalTasks = (int) FetchValue( $db, "SELECT COUNT(*) FROM tasks WHERE {$where}", $params );
		$lastPage   = max( 1, (int) ceil( $totalTasks / $perPage ) );
		$pageNumber = min( max( 1, (int) $project[ 'currentPage' ] ), $lastPage );

		// Sort column and direction come from fixed lists, never from input
		// The newest task number breaks any remaining tie
		$sortBy    = ( isset( SORT_COLUMNS[ $project[ 'sortBy' ] ] ) === true ) ? $project[ 'sortBy' ] : 'status';
		$direction = ( (int) $project[ 'sortAscending' ] === 1 ) ? 'ASC' : 'DESC';
		$second    = ( $sortBy === 'modified' ) ? 'status DESC' : 'modified DESC';
		$third     = ( $sortBy === 'category' ) ? 'status DESC' : 'category ASC';
		$offset    = ( $pageNumber - 1 ) * $perPage;

		$tasks = FetchAllRows( $db, 'SELECT taskId, category, summary, description, type, status, modified FROM tasks'
		 . " WHERE {$where} ORDER BY " . SORT_COLUMNS[ $sortBy ] . " {$direction}, {$second}, {$third}, taskId DESC"
		 . " LIMIT {$offset}, {$perPage}", $params );

		$project[ 'sortBy' ] = $sortBy;
	}

	// A line under the toolbar when there is nothing to list
	if( $project === null )
	{
		$note = 'No active projects. Create one, unarchive one or import a backup.';
	}
	elseif( $totalTasks === 0 )
	{
		$note = ( $search[ 'terms' ] !== '' ) ? 'No tasks match the search.' : 'This project has no tasks yet.';
	}
	else
	{
		$note = '';
	}

	// Values the template reads as [onshow.x] or [var.x]
	$vars = array(
		'note'          => $note,
		'hasNote'       => ( $note !== '' ) ? 1 : 0,
		'csrf'          => $_SESSION[ 'csrf' ],
		'hasProject'    => ( $project !== null ) ? 1 : 0,
		'off'           => ( $project !== null ) ? '' : 'disabled',
		'projectId'     => $project[ 'id' ] ?? 0,
		'projectName'   => $project[ 'name' ] ?? '',
		'title'         => $project[ 'name' ] ?? 'No active projects',
		'hasArchived'   => ( count( $archived ) > 0 ) ? 1 : 0,
		'firstCategory' => $categories[ 0 ][ 'name' ] ?? '',
		'firstType'     => $types[ 0 ][ 'name' ] ?? '',
		'firstStatus'   => $statuses[ 0 ][ 'name' ] ?? '',
		'searchTerms'   => $search[ 'terms' ],
		'searchAll'     => ( $search[ 'all' ] === true ) ? 1 : 0,
		'searching'     => ( $search[ 'terms' ] !== '' ) ? 1 : 0,
		'hasError'      => ( $error !== '' ) ? 1 : 0,
		'error'         => $error,
		'totalTasks'    => $totalTasks,
		'taskFrom'      => ( $totalTasks === 0 ) ? 0 : ( $pageNumber - 1 ) * $perPage + 1,
		'taskTo'        => ( $pageNumber - 1 ) * $perPage + count( $tasks ),
		'arrowId'       => SortArrow( $project, 'id' ),
		'arrowCategory' => SortArrow( $project, 'category' ),
		'arrowSummary'  => SortArrow( $project, 'summary' ),
		'arrowType'     => SortArrow( $project, 'type' ),
		'arrowModified' => SortArrow( $project, 'modified' ),
		'arrowStatus'   => SortArrow( $project, 'status' ),
	);

	$TBS = StartTemplate( 'page.html', $vars );

	$TBS->MergeBlock( 'projects', $projects );
	$TBS->MergeBlock( 'archived', $archived );
	$TBS->MergeBlock( 'categoriesNT', $categories );
	$TBS->MergeBlock( 'typesNT', $types );
	$TBS->MergeBlock( 'statusesNT', $statuses );
	$TBS->MergeBlock( 'types', $types );
	$TBS->MergeBlock( 'categories', $categories );
	$TBS->MergeBlock( 'tasks', $tasks );
	$TBS->PlugIn( TBS_NAVBAR, 'page', '', $pageNumber, $totalTasks, $perPage );

	$TBS->Show();
}

// The arrow after a column title, as in the old ssit (down for ascending)
function SortArrow( ?array $project, string $column ): string
{
	if( ( $project === null ) || ( $project[ 'sortBy' ] !== $column ) )
	{
		return '';
	}

	return ( (int) $project[ 'sortAscending' ] === 1 ) ? '↓' : '↑';
}

// Turns a list of names into rows for MergeBlock
function NameRows( array $names ): array
{
	return array_map( fn( $name ) => array( 'name' => $name ), $names );
}

//------------------------------------------------------------------------------
// The login page, or on first run, the page that makes the password hash
function ShowLogin( bool $setup, string $message, string $newHash ): void
{
	$TBS = StartTemplate( 'login.html', array(
		'csrf'       => $_SESSION[ 'csrf' ],
		'setup'      => ( $setup === true ) ? 1 : 0,
		'hasMessage' => ( $message !== '' ) ? 1 : 0,
		'message'    => $message,
		'hasHash'    => ( $newHash !== '' ) ? 1 : 0,
		'newHash'    => $newHash,
	) );

	$TBS->Show();
}

//------------------------------------------------------------------------------
// A bare page for errors that stop everything
function ShowFatal( string $message ): void
{
	echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>ssit</title></head><body><p>'
	 . htmlspecialchars( $message, ENT_QUOTES ) . '</p></body></html>';
	exit;
}

//------------------------------------------------------------------------------
// Loads a template with its values, and no access to PHP globals
function StartTemplate( string $file, array $vars ): clsTinyButStrong
{
	$TBS = new clsTinyButStrong;

	$TBS->SetOption( 'charset', 'UTF-8' );

	$TBS->VarRef = $vars;

	$TBS->LoadTemplate( SSIT_PRIVATE . '/templates/' . $file );

	return $TBS;
}

<?php
//------------------------------------------------------------------------------
//
// Pages: the tracker, the login page and the fatal error page
//
// Templates are plain PHP files that read their values from $t
// Every value printed into HTML goes through Escape(), no exceptions
//
//------------------------------------------------------------------------------

// Escapes a value for HTML text and for quoted attributes
function Escape($value): string
{
	return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// One pager cell, a link when enabled or the bare glyph when not
function PagerCell(string $glyph, int $page, bool $enabled): string
{
	if ($enabled === false) {
		return $glyph;
	}

	return '<a data-action="page" data-page="' . $page . '" class="hover">' . $glyph . '</a>';
}

// First and last page numbers of the 3-wide window around the current page
function PagerWindow(int $current, int $last): array
{
	$end   = min($last, max(1, $current - 1) + 2);
	$start = max(1, $end - 2);

	return array($start, $end);
}

//------------------------------------------------------------------------------
function ShowPage(PDO $db, array $config, string $error): void
{
	EnsureCurrentProject($db);

	$project  = CurrentProject($db);

	// Each project comes with its number of open and closed tasks, shown in the dropdowns
	$countSql = 'SELECT p.id, p.name,'
		. " COALESCE( SUM( t.status = 'opened' ), 0 ) AS openCount,"
		. " COALESCE( SUM( t.status = 'closed' ), 0 ) AS closedCount"
		. ' FROM projects p LEFT JOIN tasks t ON t.projectId = p.id'
		. ' WHERE p.archived = %d GROUP BY p.id, p.name ORDER BY %s';

	$projects = FetchAllRows($db, sprintf($countSql, 0, 'p.id DESC'));
	$archived = FetchAllRows($db, sprintf($countSql, 1, 'p.name'));

	$types    = ListNames($db, 'types');
	$statuses = ListNames($db, 'statuses');
	$search   = $_SESSION['search'] ?? array('terms' => '', 'all' => false);

	$categories = array();
	$tasks      = array();
	$totalTasks = 0;
	$pageNumber = 1;
	$perPage    = max(1, (int) $config['tasksPerPage']);
	$lastPage   = 1;

	if ($project !== null) {
		$categories = ListNames($db, 'categories', (int) $project['id']);

		// Search terms become LIKE patterns, with LIKE's own wildcards escaped
		$where  = 'projectId = ?';
		$params = array($project['id']);
		$likes  = array();

		foreach (explode(',', $search['terms']) as $term) {
			$term = trim($term);

			if ($term !== '') {
				$likes[]  = 'summary LIKE ?';
				$params[] = '%' . addcslashes($term, '%_\\') . '%';
			}
		}

		if (count($likes) > 0) {
			$where .= ' AND (' . implode(($search['all'] === true) ? ' AND ' : ' OR ', $likes) . ')';
		}

		// The count uses the same filter, so paging matches what is shown
		$totalTasks = (int) FetchValue($db, "SELECT COUNT(*) FROM tasks WHERE {$where}", $params);
		$lastPage   = max(1, (int) ceil($totalTasks / $perPage));
		$pageNumber = min(max(1, (int) $project['currentPage']), $lastPage);

		// Sort column and direction come from fixed lists, never from input
		// The newest task number breaks any remaining tie
		$sortBy    = (isset(SORT_COLUMNS[$project['sortBy']]) === true) ? $project['sortBy'] : 'status';
		$direction = ((int) $project['sortAscending'] === 1) ? 'ASC' : 'DESC';
		$second    = ($sortBy === 'modified') ? 'status DESC' : 'modified DESC';
		$third     = ($sortBy === 'category') ? 'status DESC' : 'category ASC';
		$offset    = ($pageNumber - 1) * $perPage;

		$tasks = FetchAllRows($db, 'SELECT taskId, category, summary, description, type, status, modified FROM tasks'
			. " WHERE {$where} ORDER BY " . SORT_COLUMNS[$sortBy] . " {$direction}, {$second}, {$third}, taskId DESC"
			. " LIMIT {$offset}, {$perPage}", $params);

		$project['sortBy'] = $sortBy;
	}

	// A line under the toolbar when there is nothing to list
	if ($project === null) {
		$note = 'No active projects. Create one, unarchive one or import a backup.';
	} elseif ($totalTasks === 0) {
		$note = ($search['terms'] !== '') ? 'No tasks match the search.' : 'This project has no tasks yet.';
	} else {
		$note = '';
	}

	// Everything the template reads, as $t
	$t = array(
		'csrf'       => $_SESSION['csrf'],
		'project'    => $project,
		'hasProject' => ($project !== null),
		'title'      => $project['name'] ?? 'No active projects',
		'projects'   => $projects,
		'archived'   => $archived,
		'categories' => $categories,
		'types'      => $types,
		'statuses'   => $statuses,
		'tasks'      => $tasks,
		'search'     => $search,
		'note'       => $note,
		'error'      => $error,
		'totalTasks' => $totalTasks,
		'pageNumber' => $pageNumber,
		'lastPage'   => $lastPage,
		'taskFrom'   => ($totalTasks === 0) ? 0 : ($pageNumber - 1) * $perPage + 1,
		'taskTo'     => ($pageNumber - 1) * $perPage + count($tasks),
		'arrows'     => array(),
	);

	foreach (array('id', 'category', 'summary', 'type', 'modified', 'status') as $column) {
		$t['arrows'][$column] = SortArrow($project, $column);
	}

	RenderTemplate('page.php', $t);
}

// The arrow after a column title, as in the old ssit (down for ascending)
function SortArrow(?array $project, string $column): string
{
	if (($project === null) || ($project['sortBy'] !== $column)) {
		return '';
	}

	return ((int) $project['sortAscending'] === 1) ? '↓' : '↑';
}

//------------------------------------------------------------------------------
// The login page, or on first run, the page that makes the password hash
function ShowLogin(bool $setup, string $message, string $newHash): void
{
	RenderTemplate('login.php', array(
		'csrf'    => $_SESSION['csrf'],
		'setup'   => $setup,
		'message' => $message,
		'newHash' => $newHash,
	));
}

//------------------------------------------------------------------------------
// A bare page for errors that stop everything
function ShowFatal(string $message): void
{
	echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>ssit</title></head><body><p>'
		. htmlspecialchars($message, ENT_QUOTES) . '</p></body></html>';
	exit;
}

//------------------------------------------------------------------------------
// Runs a template file with its values in $t, and nothing else in scope
function RenderTemplate(string $file, array $t): void
{
	require SSIT_PRIVATE . '/templates/' . $file;
}

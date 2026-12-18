<?php
//------------------------------------------------------------------------------
//
// Database: connection, first-run setup and the one-time upgrade of old data
//
//------------------------------------------------------------------------------

// The ssit data tables, parents before children
const DATA_TABLES = array( 'projects', 'tasks', 'categories', 'types', 'statuses' );

//------------------------------------------------------------------------------
// Connects with PDO and makes sure the tables are in their current shape
function OpenDatabase( array $c ): PDO
{
	$db = new PDO(
		"mysql:host={$c[ 'host' ]};dbname={$c[ 'name' ]};charset=utf8mb4",
		$c[ 'user' ],
		$c[ 'pass' ],
		array(
			PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // every failure throws
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES   => false,                  // real server-side prepared statements
		)
	);

	PrepareSchema( $db );

	return $db;
}

//------------------------------------------------------------------------------
// One cheap query per request decides between nothing, setup and upgrade
function PrepareSchema( PDO $db ): void
{
	try
	{
		$hasArchived = $db->query( "SHOW COLUMNS FROM projects LIKE 'archived'" )->fetch();
	}
	catch( PDOException $e )
	{
		// No projects table yet, so this is an empty database
		CreateTables( $db );
		return;
	}

	if( $hasArchived === false )
	{
		// A projects table without the archived column is the old ssit
		UpgradeTables( $db );
	}
}

//------------------------------------------------------------------------------
// Creates every table that is missing and seeds types and statuses
function CreateTables( PDO $db ): void
{
	$db->exec( "CREATE TABLE IF NOT EXISTS projects (
		id            INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
		name          VARCHAR(32) NOT NULL,
		`current`     TINYINT(1) NOT NULL DEFAULT 0,
		archived      TINYINT(1) NOT NULL DEFAULT 0,
		currentPage   INT NOT NULL DEFAULT 1,
		sortBy        VARCHAR(16) NOT NULL DEFAULT 'status',
		sortAscending TINYINT(1) NOT NULL DEFAULT 0,
		UNIQUE KEY projectName (name)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );

	$db->exec( "CREATE TABLE IF NOT EXISTS tasks (
		id          INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
		taskId      INT NOT NULL,
		projectId   INT NOT NULL,
		category    VARCHAR(32) NOT NULL,
		summary     VARCHAR(128) NOT NULL,
		description VARCHAR(1024) NOT NULL,
		type        VARCHAR(32) NOT NULL,
		status      VARCHAR(32) NOT NULL,
		modified    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		UNIQUE KEY projectTask (projectId, taskId),
		CONSTRAINT tasksProject FOREIGN KEY (projectId) REFERENCES projects (id) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );

	$db->exec( "CREATE TABLE IF NOT EXISTS categories (
		id           INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
		projectId    INT NOT NULL,
		name         VARCHAR(32) NOT NULL,
		displayOrder INT NOT NULL,
		CONSTRAINT categoriesProject FOREIGN KEY (projectId) REFERENCES projects (id) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );

	$db->exec( "CREATE TABLE IF NOT EXISTS types (
		id           INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
		name         VARCHAR(32) NOT NULL,
		displayOrder INT NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );

	$db->exec( "CREATE TABLE IF NOT EXISTS statuses (
		id           INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
		name         VARCHAR(32) NOT NULL,
		displayOrder INT NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );

	CreateLoginAttempts( $db );

	// Seed the lists only when they are empty
	if( (int) $db->query( 'SELECT COUNT(*) FROM types' )->fetchColumn() === 0 )
	{
		$db->exec( "INSERT INTO types (name, displayOrder) VALUES ('Feature', 0), ('Bug', 1)" );
	}

	SeedStatuses( $db );
}

//------------------------------------------------------------------------------
// Failed logins, used for the lockout (attemptedAt is a Unix time)
function CreateLoginAttempts( PDO $db ): void
{
	$db->exec( "CREATE TABLE IF NOT EXISTS loginAttempts (
		ip          VARCHAR(45) NOT NULL,
		attemptedAt INT UNSIGNED NOT NULL,
		KEY ipTime (ip, attemptedAt)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );
}

//------------------------------------------------------------------------------
// The status toggle relies on opened and closed existing
function SeedStatuses( PDO $db ): void
{
	if( (int) $db->query( 'SELECT COUNT(*) FROM statuses' )->fetchColumn() === 0 )
	{
		$db->exec( "INSERT INTO statuses (name, displayOrder) VALUES ('opened', 0), ('closed', 1)" );
	}
}

//------------------------------------------------------------------------------
// One-time upgrade of the old ssit tables, keeping all data
//
// MySQL can't roll back table changes, so every step is safe to repeat. The
// archived column is added last, so if anything fails the whole upgrade simply
// runs again on the next request.
function UpgradeTables( PDO $db ): void
{
	// 1. utf8mb4 first, so the text repair below can store any character
	foreach( DATA_TABLES as $table )
	{
		$db->exec( "ALTER TABLE `{$table}` CONVERT TO CHARACTER SET utf8mb4" );
	}

	// 2. Repair the text the old input filters left behind
	RepairText( $db, 'projects', array( 'name' ), array( 'name' ) );
	RepairText( $db, 'categories', array( 'name' ), array( 'name' ) );
	RepairText( $db, 'types', array( 'name' ), array( 'name' ) );
	RepairText( $db, 'statuses', array( 'name' ), array( 'name' ) );
	RepairText( $db, 'tasks', array( 'category', 'summary', 'description', 'type', 'status' ), array( 'category', 'type', 'status' ) );

	// 3. Rows whose project no longer exists would block the foreign keys
	$db->exec( 'DELETE FROM tasks WHERE projectId NOT IN (SELECT id FROM projects)' );
	$db->exec( 'DELETE FROM categories WHERE projectId NOT IN (SELECT id FROM projects)' );

	// 4. Duplicates would block the unique keys
	foreach( $db->query( 'SELECT DISTINCT p.id, p.name FROM projects p JOIN projects q ON p.name = q.name AND p.id > q.id' )->fetchAll() as $row )
	{
		$db->prepare( 'UPDATE projects SET name = ? WHERE id = ?' )
		 ->execute( array( mb_substr( $row[ 'name' ], 0, 24 ) . ' (' . $row[ 'id' ] . ')', $row[ 'id' ] ) );
	}

	foreach( $db->query( 'SELECT DISTINCT t.id, t.projectId FROM tasks t JOIN tasks u ON t.projectId = u.projectId AND t.taskId = u.taskId AND t.id > u.id' )->fetchAll() as $row )
	{
		// Give the duplicate the next free task number, without touching its modified time
		$next = $db->prepare( 'SELECT MAX(taskId) + 1 FROM tasks WHERE projectId = ?' );
		$next->execute( array( $row[ 'projectId' ] ) );

		$db->prepare( 'UPDATE tasks SET taskId = ?, modified = modified WHERE id = ?' )
		 ->execute( array( (int) $next->fetchColumn(), $row[ 'id' ] ) );
	}

	// 5. Keys and foreign keys
	if( IndexExists( $db, 'projects', 'projectName' ) === false )
	{
		$db->exec( 'ALTER TABLE projects ADD UNIQUE KEY projectName (name)' );
	}

	if( IndexExists( $db, 'tasks', 'projectTask' ) === false )
	{
		$db->exec( 'ALTER TABLE tasks ADD UNIQUE KEY projectTask (projectId, taskId)' );
	}

	if( IndexExists( $db, 'tasks', 'tasksProject' ) === false )
	{
		$db->exec( 'ALTER TABLE tasks ADD CONSTRAINT tasksProject FOREIGN KEY (projectId) REFERENCES projects (id) ON DELETE CASCADE' );
	}

	if( IndexExists( $db, 'categories', 'categoriesProject' ) === false )
	{
		$db->exec( 'ALTER TABLE categories ADD CONSTRAINT categoriesProject FOREIGN KEY (projectId) REFERENCES projects (id) ON DELETE CASCADE' );
	}

	// 6. New table and the statuses the app relies on
	CreateLoginAttempts( $db );
	SeedStatuses( $db );

	// 7. Old sort names were stored capitalized at times
	$db->exec( 'UPDATE projects SET sortBy = LOWER(sortBy)' );

	// 8. projects: active becomes current, theme goes, archived arrives last
	if( ColumnExists( $db, 'projects', 'active' ) === true )
	{
		$db->exec( 'ALTER TABLE projects CHANGE active `current` TINYINT(1) NOT NULL DEFAULT 0' );
	}

	if( ColumnExists( $db, 'projects', 'theme' ) === true )
	{
		$db->exec( 'ALTER TABLE projects DROP COLUMN theme' );
	}

	// The old columns had no defaults, which new projects rely on
	$db->exec( "ALTER TABLE projects MODIFY currentPage INT NOT NULL DEFAULT 1, MODIFY sortBy VARCHAR(16) NOT NULL DEFAULT 'status', MODIFY sortAscending TINYINT(1) NOT NULL DEFAULT 0" );

	$db->exec( 'ALTER TABLE projects ADD archived TINYINT(1) NOT NULL DEFAULT 0 AFTER `current`' );
}

//------------------------------------------------------------------------------
// Rewrites the given text columns of one table with cleanOldText
// $nameColumns also lose the stray backslashes the old name escaping left
function RepairText( PDO $db, string $table, array $columns, array $nameColumns ): void
{
	$rows = $db->query( 'SELECT id, ' . implode( ', ', $columns ) . " FROM `{$table}`" )->fetchAll();

	// Tasks keep their modified time, which would otherwise jump to now
	$keep = ( $table === 'tasks' ) ? ', modified = modified' : '';

	foreach( $rows as $row )
	{
		foreach( $columns as $column )
		{
			$text = (string) $row[ $column ];
			$fix  = CleanOldText( $text, in_array( $column, $nameColumns, true ) );

			if( $fix !== $text )
			{
				$db->prepare( "UPDATE `{$table}` SET `{$column}` = ?{$keep} WHERE id = ?" )->execute( array( $fix, $row[ 'id' ] ) );
			}
		}
	}
}

//------------------------------------------------------------------------------
// Undoes what the old ssit did to stored text (also used for old exports)
//
// - FILTER_SANITIZE_STRING stored ' and " as HTML entities (numbers 39 and 34)
// - Names were escaped with a backslash before _ and %, which MySQL keeps
// - Text may have been double-encoded through a latin1 connection
function CleanOldText( string $text, bool $isName ): string
{
	$text = str_replace( array( '&#39;', '&#34;' ), array( "'", '"' ), $text );

	if( $isName === true )
	{
		$text = str_replace( array( '\\_', '\\%' ), array( '_', '%' ), $text );
	}

	return UndoDoubleEncoding( $text ) ?? $text;
}

//------------------------------------------------------------------------------
// Returns the repaired text if $text is UTF-8 that was stored double-encoded
// through a latin1 connection, or null if it is fine as it is
//
// Each character is turned back into the single latin1 byte MySQL made of it.
// Only when those bytes form valid UTF-8 was the text really double-encoded.
// Correct accented or Japanese text fails that test and is left alone.
function UndoDoubleEncoding( string $text ): ?string
{
	// Plain ASCII can't be double-encoded
	if( preg_match( '/[^\x00-\x7F]/', $text ) !== 1 )
	{
		return null;
	}

	// MySQL's latin1 is really cp1252, which puts these characters on bytes 0x80 to 0x9F
	static $cp1252 = array(
		0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84, 0x2026 => 0x85, 0x2020 => 0x86,
		0x2021 => 0x87, 0x02C6 => 0x88, 0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C,
		0x017D => 0x8E, 0x2018 => 0x91, 0x2019 => 0x92, 0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95,
		0x2013 => 0x96, 0x2014 => 0x97, 0x02DC => 0x98, 0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B,
		0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
	);

	$bytes = '';

	foreach( mb_str_split( $text ) as $char )
	{
		$code = mb_ord( $char );

		if( $code < 0x100 )
		{
			$bytes .= chr( $code );
		}
		elseif( isset( $cp1252[ $code ] ) === true )
		{
			$bytes .= chr( $cp1252[ $code ] );
		}
		else
		{
			// A character latin1 can't hold means the text was stored correctly
			return null;
		}
	}

	return ( ( mb_check_encoding( $bytes, 'UTF-8' ) === true ) && ( $bytes !== $text ) ) ? $bytes : null;
}

//------------------------------------------------------------------------------
// Schema checks for the upgrade
function ColumnExists( PDO $db, string $table, string $column ): bool
{
	$query = $db->prepare( 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?' );
	$query->execute( array( $table, $column ) );

	return ( (int) $query->fetchColumn() > 0 );
}

// Covers both plain keys and foreign keys, which MySQL lists as constraints
function IndexExists( PDO $db, string $table, string $name ): bool
{
	$query = $db->prepare( 'SELECT (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?)'
	 . ' + (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?)' );
	$query->execute( array( $table, $name, $table, $name ) );

	return ( (int) $query->fetchColumn() > 0 );
}

//------------------------------------------------------------------------------
// Query helpers

// All rows of a query with parameters
function FetchAllRows( PDO $db, string $sql, array $params = array() ): array
{
	$query = $db->prepare( $sql );
	$query->execute( $params );

	return $query->fetchAll();
}

// First column of the first row, or false
function FetchValue( PDO $db, string $sql, array $params = array() )
{
	$query = $db->prepare( $sql );
	$query->execute( $params );

	return $query->fetchColumn();
}

// Runs a statement and returns the number of rows it changed
function Execute( PDO $db, string $sql, array $params = array() ): int
{
	$query = $db->prepare( $sql );
	$query->execute( $params );

	return $query->rowCount();
}

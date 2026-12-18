<?php
//------------------------------------------------------------------------------
//
// Export and import
//
// Export: the five ssit data tables as one JSON file
//
//   { "exported": "...", "tables": { "projects": [ {row}, ... ], "tasks": [ ... ], ... } }
//
// Import: replaces all data with such a file. It reads both this format and
// the old ssit export (active instead of current, a theme column, no archived).
//
//------------------------------------------------------------------------------

const MAX_IMPORT_BYTES = 5242880; // 5 MB

//------------------------------------------------------------------------------
function ExportData( PDO $db ): void
{
	$export = array( 'exported' => date( 'c' ), 'tables' => array() );

	// Only the ssit tables, named one by one, login attempts excluded
	foreach( DATA_TABLES as $table )
	{
		$export[ 'tables' ][ $table ] = FetchAllRows( $db, "SELECT * FROM `{$table}` ORDER BY id" );
	}

	$json = json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );

	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="ssit-' . date( 'Y-m-d' ) . '.json"' );

	echo $json;
}

//------------------------------------------------------------------------------
// Returns '' on success or a message, and changes nothing unless it succeeds
// (main.php runs it inside a transaction)
function ImportData( PDO $db, ?array $file ): string
{
	if( ( $file === null ) || ( ( $file[ 'error' ] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) || ( is_uploaded_file( $file[ 'tmp_name' ] ) === false ) )
	{
		return 'No backup file was received.';
	}

	if( $file[ 'size' ] > MAX_IMPORT_BYTES )
	{
		return 'The backup file is larger than 5 MB.';
	}

	$data = json_decode( (string) file_get_contents( $file[ 'tmp_name' ] ), true, 64 );

	if( ( is_array( $data ) === false ) || ( is_array( $data[ 'tables' ] ?? null ) === false ) )
	{
		return 'That file is not an ssit backup.';
	}

	$tables = $data[ 'tables' ];

	foreach( array( 'projects', 'tasks', 'categories', 'types' ) as $table )
	{
		if( is_array( $tables[ $table ] ?? null ) === false )
		{
			return "The backup has no {$table} table.";
		}
	}

	// Old exports have active in their projects and need their text cleaned
	$isOld = array_key_exists( 'active', (array) ( $tables[ 'projects' ][ 0 ] ?? array() ) );

	$rows = NormalizeBackup( $tables, $isOld );

	// Children first, because of the foreign keys
	foreach( array( 'tasks', 'categories', 'projects', 'types', 'statuses' ) as $table )
	{
		Execute( $db, "DELETE FROM `{$table}`" );
	}

	foreach( $rows as $table => $list )
	{
		foreach( $list as $row )
		{
			$columns = '`' . implode( '`, `', array_keys( $row ) ) . '`';
			$marks   = implode( ', ', array_fill( 0, count( $row ), '?' ) );

			Execute( $db, "INSERT INTO `{$table}` ({$columns}) VALUES ({$marks})", array_values( $row ) );
		}
	}

	// The status toggle needs both statuses, so add whichever the backup lacked
	foreach( array( 'opened' => 0, 'closed' => 1 ) as $name => $displayOrder )
	{
		if( (int) FetchValue( $db, 'SELECT COUNT(*) FROM statuses WHERE name = ?', array( $name ) ) === 0 )
		{
			Execute( $db, 'INSERT INTO statuses (name, displayOrder) VALUES (?, ?)', array( $name, $displayOrder ) );
		}
	}

	EnsureCurrentProject( $db );

	unset( $_SESSION[ 'search' ] );

	return '';
}

//------------------------------------------------------------------------------
// Turns the file's tables into clean rows with exactly our columns, in insert order
// Values are cut to the column sizes, and rows pointing at missing projects are dropped
function NormalizeBackup( array $tables, bool $isOld ): array
{
	$rows    = array( 'projects' => array(), 'tasks' => array(), 'categories' => array(), 'types' => array(), 'statuses' => array() );
	$names   = array();
	$current = false;

	foreach( $tables[ 'projects' ] as $p )
	{
		$p    = (array) $p;
		$id   = (int) ( $p[ 'id' ] ?? 0 );
		$name = BackupText( $p[ 'name' ] ?? '', 32, $isOld, true );

		if( ( $id <= 0 ) || ( $name === '' ) )
		{
			continue;
		}

		// Names must stay unique, so a repeat gets its id appended
		if( isset( $names[ mb_strtolower( $name ) ] ) === true )
		{
			$name = mb_substr( $name, 0, 24 ) . " ({$id})";
		}

		$names[ mb_strtolower( $name ) ] = true;

		$archived  = ( (int) ( $p[ 'archived' ] ?? 0 ) === 1 ) ? 1 : 0;
		$isCurrent = ( ( $current === false ) && ( $archived === 0 ) && ( (int) ( $p[ 'current' ] ?? $p[ 'active' ] ?? 0 ) === 1 ) ) ? 1 : 0;
		$sortBy    = strtolower( (string) ( $p[ 'sortBy' ] ?? '' ) );

		$current = ( $current === true ) || ( $isCurrent === 1 );

		$rows[ 'projects' ][ $id ] = array(
			'id'            => $id,
			'name'          => $name,
			'current'       => $isCurrent,
			'archived'      => $archived,
			'currentPage'   => max( 1, (int) ( $p[ 'currentPage' ] ?? 1 ) ),
			'sortBy'        => ( isset( SORT_COLUMNS[ $sortBy ] ) === true ) ? $sortBy : 'status',
			'sortAscending' => ( (int) ( $p[ 'sortAscending' ] ?? 0 ) === 1 ) ? 1 : 0,
		);
	}

	$taskNumbers = array();

	foreach( $tables[ 'tasks' ] as $t )
	{
		$t         = (array) $t;
		$projectId = (int) ( $t[ 'projectId' ] ?? 0 );
		$taskId    = (int) ( $t[ 'taskId' ] ?? 0 );
		$key       = "{$projectId}/{$taskId}";

		if( ( isset( $rows[ 'projects' ][ $projectId ] ) === false ) || ( $taskId <= 0 ) || ( isset( $taskNumbers[ $key ] ) === true ) )
		{
			continue;
		}

		$taskNumbers[ $key ] = true;

		$rows[ 'tasks' ][] = array(
			'id'          => ( (int) ( $t[ 'id' ] ?? 0 ) === 0 ) ? null : (int) $t[ 'id' ],
			'taskId'      => $taskId,
			'projectId'   => $projectId,
			'category'    => BackupText( $t[ 'category' ] ?? '', 32, $isOld, true ),
			'summary'     => BackupText( $t[ 'summary' ] ?? '', 128, $isOld, false ),
			'description' => BackupText( $t[ 'description' ] ?? '', 1024, $isOld, false ),
			'type'        => BackupText( $t[ 'type' ] ?? '', 32, $isOld, true ),
			'status'      => BackupText( $t[ 'status' ] ?? 'opened', 32, $isOld, true ),
			'modified'    => BackupTime( $t[ 'modified' ] ?? '' ),
		);
	}

	foreach( $tables[ 'categories' ] as $c )
	{
		$c         = (array) $c;
		$projectId = (int) ( $c[ 'projectId' ] ?? 0 );
		$name      = BackupText( $c[ 'name' ] ?? '', 32, $isOld, true );

		if( ( isset( $rows[ 'projects' ][ $projectId ] ) === true ) && ( $name !== '' ) )
		{
			$rows[ 'categories' ][] = array( 'projectId' => $projectId, 'name' => $name, 'displayOrder' => (int) ( $c[ 'displayOrder' ] ?? 0 ) );
		}
	}

	foreach( array( 'types', 'statuses' ) as $table )
	{
		foreach( (array) ( $tables[ $table ] ?? array() ) as $r )
		{
			$r    = (array) $r;
			$name = BackupText( $r[ 'name' ] ?? '', 32, $isOld, true );

			if( $name !== '' )
			{
				$rows[ $table ][] = array( 'name' => $name, 'displayOrder' => (int) ( $r[ 'displayOrder' ] ?? 0 ) );
			}
		}
	}

	$rows[ 'projects' ] = array_values( $rows[ 'projects' ] );

	return $rows;
}

// Text from a backup: always a valid string within the column size
function BackupText( $value, int $max, bool $isOld, bool $isName ): string
{
	$text = ( is_scalar( $value ) === true ) ? mb_scrub( (string) $value, 'UTF-8' ) : '';

	if( $isOld === true )
	{
		$text = CleanOldText( $text, $isName );
	}

	return mb_substr( ( $isName === true ) ? trim( $text ) : $text, 0, $max );
}

// A modified time as MySQL wants it, or now when the file's value is unusable
function BackupTime( $value ): string
{
	$time = ( is_string( $value ) === true ) ? DateTime::createFromFormat( 'Y-m-d H:i:s', $value ) : false;

	return ( $time === false ) ? date( 'Y-m-d H:i:s' ) : $time->format( 'Y-m-d H:i:s' );
}

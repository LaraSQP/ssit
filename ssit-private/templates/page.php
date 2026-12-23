<?php
// The tracker page
// Reads its values from $t, and prints every one through Escape()
// $off disables the controls that need a current project
$off     = ($t['hasProject'] === true) ? '' : 'disabled';
$project = $t['project'];
?>
<!doctype html>
<html lang="en">

<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<meta name="description" content="ssit, a minimalist single-seater issue tracker." />
	<meta name="csrf" content="<?= Escape($t['csrf']) ?>" />

	<title>ssit v2.3 - <?= Escape($t['title']) ?></title>

	<link rel="icon" href="assets/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="assets/favicon.png" sizes="32x32" type="image/png" />
	<link rel="stylesheet" href="assets/codicons/codicon.css" />
	<link rel="stylesheet" href="assets/app.css" />
	<script src="assets/tooltip.js" defer></script>
	<script src="assets/app.js" defer></script>
</head>

<body>
	<!--Toolbar, one row: task tools on the left, projects and session on the right-->
	<div class="toolbar">
		<!--Task tools-->
		<button
			type="button"
			class="icon"
			title="New task"
			aria-label="New task"
			data-toggle="NewTask"
			data-focus="summary"
			autofocus
			<?= $off ?>>
			<i class="codicon codicon-add"></i>
		</button>
		<button
			type="button"
			class="icon"
			title="Attributes"
			aria-label="Attributes"
			data-toggle="Attributes"
			data-focus="newItem"
			<?= $off ?>>
			<i class="codicon codicon-tag"></i>
		</button>
		<button
			type="button"
			class="icon"
			title="Search"
			aria-label="Search"
			data-toggle="SearchTasks"
			data-focus="terms"
			<?= $off ?>>
			<i class="codicon codicon-search"></i>
		</button>
		<?php if ($t['search']['terms'] !== '') { ?>
			<button
				type="button"
				class="icon"
				title="Show all tasks"
				aria-label="Show all tasks"
				data-action="showAll">
				<i class="codicon codicon-clear-all"></i>
			</button>
		<?php } ?>

		<!--Pushes everything after it to the right-->
		<span class="spacer"></span>

		<!--Projects, unarchived only, with each project's open task count-->
		<span>Projects:</span>
		<div id="ProjectSelect" class="dropdown em12" data-current="<?= Escape($project['id'] ?? 0) ?>">
			<button
				type="button"
				aria-haspopup="listbox"
				aria-expanded="false"
				aria-label="Projects"
				<?= $off ?>>
				<?= Escape($t['title']) ?>
			</button>
			<ul role="listbox" aria-label="Projects" hidden>
				<?php foreach ($t['projects'] as $row) { ?>
					<li role="option" data-value="<?= Escape($row['id']) ?>">
						<span class="name"><?= Escape($row['name']) ?></span>
						<span class="count" title="Open / closed"><?= Escape($row['openCount']) ?> / <?= Escape($row['closedCount']) ?></span>
					</li>
				<?php } ?>
			</ul>
		</div>

		<?php if (count($t['archived']) > 0) { ?>
			<!--Archived projects, picking one unarchives it-->
			<div id="ArchivedSelect" class="dropdown em12" data-current="">
				<button
					type="button"
					aria-haspopup="listbox"
					aria-expanded="false"
					aria-label="Archived projects">
					Archived
				</button>
				<ul role="listbox" aria-label="Archived projects" hidden>
					<?php foreach ($t['archived'] as $row) { ?>
						<li role="option" data-value="<?= Escape($row['id']) ?>">
							<span class="name"><?= Escape($row['name']) ?></span>
							<span class="count" title="Open / closed"><?= Escape($row['openCount']) ?> / <?= Escape($row['closedCount']) ?></span>
						</li>
					<?php } ?>
				</ul>
			</div>
		<?php } ?>

		<!--New project-->
		<form method="post" action="index.php" id="NewProject" class="invisible">
			<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
			<input type="hidden" name="action" value="newProject" />
			<input
				type="text"
				name="name"
				size="20"
				maxlength="32"
				aria-label="New project name" />
		</form>
		<button
			type="button"
			class="icon"
			title="New project"
			aria-label="New project"
			data-toggle="NewProject"
			data-focus="name">
			<i class="codicon codicon-new-folder"></i>
		</button>

		<!--Rename project-->
		<form method="post" action="index.php" id="RenameProject" class="invisible">
			<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
			<input type="hidden" name="action" value="renameProject" />
			<input
				type="text"
				name="name"
				size="20"
				maxlength="32"
				value="<?= Escape($project['name'] ?? '') ?>"
				aria-label="Project name" />
		</form>
		<button
			type="button"
			class="icon"
			title="Rename project"
			aria-label="Rename project"
			data-toggle="RenameProject"
			data-focus="name"
			<?= $off ?>>
			<i class="codicon codicon-rename"></i>
		</button>

		<!--Archive project-->
		<button
			type="button"
			class="icon"
			title="Archive project"
			aria-label="Archive project"
			data-action="archiveProject"
			data-confirm="The project will be archived. Its tasks stay as they are.&#10;&#10;Are you sure?"
			<?= $off ?>>
			<i class="codicon codicon-archive"></i>
		</button>

		<!--Delete project-->
		<button
			type="button"
			class="icon"
			title="Delete project"
			aria-label="Delete project"
			data-action="deleteProject"
			data-confirm="The entire project will be wiped out.&#10;&#10;Are you sure?"
			<?= $off ?>>
			<i class="codicon codicon-trash"></i>
		</button>

		<span class="gap"></span>

		<!--Export, downloads every table as one JSON file-->
		<button
			type="button"
			class="icon"
			title="Export"
			aria-label="Export"
			data-href="index.php?action=export">
			<i class="codicon codicon-export"></i>
		</button>

		<!--Import, replaces all data with a JSON backup-->
		<form
			method="post"
			action="index.php"
			id="ImportForm"
			class="invisible"
			enctype="multipart/form-data">
			<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
			<input type="hidden" name="action" value="import" />
			<input type="file" name="backup" id="ImportFile" accept=".json,application/json" />
		</form>
		<button
			type="button"
			class="icon"
			title="Import"
			aria-label="Import"
			data-import="ImportFile">
			<i class="codicon codicon-cloud-upload"></i>
		</button>

		<span class="gap"></span>

		<!--Log out-->
		<button
			type="button"
			class="icon"
			title="Log out"
			aria-label="Log out"
			data-action="logout">
			<i class="codicon codicon-sign-out"></i>
		</button>
	</div>

	<?php if ($t['error'] !== '') { ?>
		<!--Error from the last action-->
		<h3 class="boldRed"><?= Escape($t['error']) ?></h3>
	<?php } ?>

	<!--New task, also cloned below a row to edit that task-->
	<div id="NewTask" class="newTask">
		<form method="post" action="index.php" class="noTop">
			<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
			<input type="hidden" name="action" value="saveTask" />
			<input type="hidden" name="taskId" value="-1" />
			<table class="wide">
				<tr>
					<td class="em12 alignTop">
						<!--Category-->
						<p>Category:</p>
						<select name="category" class="wide" size="10">
							<?php foreach ($t['categories'] as $index => $name) { ?>
								<option value="<?= Escape($name) ?>" <?= ($index === 0) ? ' selected' : '' ?>>
									<?= Escape($name) ?>
								</option>
							<?php } ?>
						</select>
						<input class="buttonWidth topMargin" type="submit" value="Commit" />
					</td>
					<td class="leftPadding">
						<!--Summary-->
						<p>Summary (&lt;= 128 chars):</p>
						<input
							type="text"
							name="summary"
							class="wide"
							maxlength="128"
							required />
						<!--Description-->
						<p>Description (&lt;= 1024 chars):</p>
						<textarea
							name="description"
							class="noResize wide noPad"
							rows="10"
							maxlength="1024"></textarea>
					</td>
					<td class="em12 alignTop leftPadding">
						<!--Type-->
						<p>Type:</p>
						<select name="type" class="wide" size="4">
							<?php foreach ($t['types'] as $index => $name) { ?>
								<option value="<?= Escape($name) ?>" <?= ($index === 0) ? ' selected' : '' ?>><?= Escape($name) ?></option>
							<?php } ?>
						</select>
						<!--Status-->
						<p>Status:</p>
						<select name="status" class="wide" size="6">
							<?php foreach ($t['statuses'] as $index => $name) { ?>
								<option value="<?= Escape($name) ?>" <?= ($index === 0) ? ' selected' : '' ?>>
									<?= Escape($name) ?>
								</option>
							<?php } ?>
						</select>
					</td>
				</tr>
			</table>
		</form>
	</div>

	<!--Attributes, types for all projects and categories for this one-->
	<div id="Attributes" class="attributes">
		<table>
			<tr>
				<td>
					<!--Types-->
					<form method="post" action="index.php" class="noPad" data-list-form="Types">
						<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
						<input type="hidden" name="action" value="saveTypes" />
						<table>
							<tr>
								<td>Types (&lt;= 32 chars):</td>
								<td></td>
							</tr>
							<tr>
								<td class="em12 alignTop">
									<select id="Types" name="items[]" class="em12" size="10">
										<?php foreach ($t['types'] as $name) { ?>
											<option value="<?= Escape($name) ?>">
												<?= Escape($name) ?>
											</option>
										<?php } ?>
									</select>
								</td>
								<td class="alignTop rightPadding leftPadding">
									<input
										class="buttonWidth"
										type="button"
										value="Up"
										data-list="Types"
										data-list-op="up" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="button"
										value="Down"
										data-list="Types"
										data-list-op="down" />
									<br />
									<input
										type="text"
										name="newItem"
										class="topMargin"
										size="20"
										maxlength="32"
										data-list="Types"
										aria-label="New type" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="button"
										value="Delete"
										data-list="Types"
										data-list-op="remove" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="submit"
										value="Commit" />
								</td>
							</tr>
						</table>
					</form>
				</td>
				<td class="leftBorder"></td>
				<td>
					<!--Categories-->
					<form
						method="post"
						action="index.php"
						class="noPad"
						data-list-form="Categories">
						<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
						<input type="hidden" name="action" value="saveCategories" />
						<table class="leftMargin">
							<tr>
								<td>Categories (&lt;= 32 chars):</td>
								<td></td>
							</tr>
							<tr>
								<td class="em12 alignTop">
									<select
										id="Categories"
										name="items[]"
										class="em12"
										size="10">
										<?php foreach ($t['categories'] as $name) { ?>
											<option value="<?= Escape($name) ?>">
												<?= Escape($name) ?>
											</option>
										<?php } ?>
									</select>
								</td>
								<td class="alignTop leftPadding">
									<input
										class="buttonWidth"
										type="button"
										value="Up"
										data-list="Categories"
										data-list-op="up" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="button"
										value="Down"
										data-list="Categories"
										data-list-op="down" />
									<br />
									<input
										type="text"
										class="topMargin"
										size="20"
										maxlength="32"
										data-list="Categories"
										aria-label="New category" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="button"
										value="Delete"
										data-list="Categories"
										data-list-op="remove" />
									<br />
									<input
										class="buttonWidth topMargin"
										type="submit"
										value="Commit" />
								</td>
							</tr>
						</table>
					</form>
				</td>
			</tr>
			<tr>
				<td colspan="3">
					<div class="boldRed topMargin">
						Click on 'Commit' after all additions, deletions, and modifications have
						been made or all changes will be lost.
					</div>
				</td>
			</tr>
		</table>
	</div>

	<!--Search tasks-->
	<div id="SearchTasks" class="searchTasks">
		<form method="post" action="index.php" class="noTop">
			<input type="hidden" name="csrf" value="<?= Escape($t['csrf']) ?>" />
			<input type="hidden" name="action" value="search" />
			<table class="wide">
				<tr>
					<td>
						<p>Search for comma separated keywords:</p>
						<input
							type="text"
							name="terms"
							class="wide"
							maxlength="256"
							value="<?= Escape($t['search']['terms']) ?>" />
					</td>
				</tr>
				<tr>
					<td>
						<label>
							<input
								type="radio"
								name="mode"
								value="any"
								<?= ($t['search']['all'] === true) ? '' : 'checked' ?> />
							Any
						</label>
						<label class="leftPadding leftMargin">
							<input
								type="radio"
								name="mode"
								value="all"
								<?= ($t['search']['all'] === true) ? 'checked' : '' ?> />
							All
						</label>
					</td>
				</tr>
			</table>
		</form>
	</div>

	<?php if ($t['hasProject'] === true) { ?>
		<!--List of tasks, clicking a row opens its edit form-->
		<table id="Tasks" class="tasks wide hover">
			<tr>
				<th data-action="sort" data-column="id" class="alignRight">Id<?= Escape($t['arrows']['id']) ?></th>
				<th data-action="sort" data-column="category" class="alignLeft">
					Category<?= Escape($t['arrows']['category']) ?>
				</th>
				<th></th>
				<th></th>
				<th data-action="sort" data-column="summary" class="alignLeft">
					Summary<?= Escape($t['arrows']['summary']) ?>
				</th>
				<th data-action="sort" data-column="type" class="alignLeft">
					Type<?= Escape($t['arrows']['type']) ?>
				</th>
				<th data-action="sort" data-column="modified" class="alignLeft">
					Modified<?= Escape($t['arrows']['modified']) ?>
				</th>
				<th data-action="sort" data-column="status">Status<?= Escape($t['arrows']['status']) ?></th>
				<th class="invisible"></th>
			</tr>

			<?php foreach ($t['tasks'] as $row) { ?>
				<tr
					class="task <?= ($row['status'] === 'closed') ? 'tasksClosed' : '' ?>"
					data-task="<?= Escape($row['taskId']) ?>"
					data-category="<?= Escape($row['category']) ?>"
					data-type="<?= Escape($row['type']) ?>"
					data-status="<?= Escape($row['status']) ?>">
					<td class="alignRight"><?= Escape($row['taskId']) ?></td>
					<td class="nowrap"><?= Escape($row['category']) ?></td>
					<td>
						<?php if ($row['status'] === 'opened') { ?>
							<button
								type="button"
								class="icon danger"
								title="Delete task"
								aria-label="Delete task"
								data-action="deleteTask"
								data-task-id="<?= Escape($row['taskId']) ?>"
								data-confirm="The task will be removed from the project.&#10;&#10;Are you sure?">
								<i class="codicon codicon-trash"></i>
							</button>
						<?php } ?>
					</td>
					<td>
						<button
							type="button"
							class="icon"
							title="Copy summary"
							aria-label="Copy summary"
							data-copy>
							<i class="codicon codicon-copy"></i>
						</button>
					</td>
					<td class="wide nowrap summary"><?= Escape($row['summary']) ?></td>
					<td class="nowrap"><?= Escape($row['type']) ?></td>
					<td class="nowrap"><?= Escape(date('m/d/Y', strtotime($row['modified']))) ?></td>
					<td>
						<?php
						// The icon shows the current state, the title and aria-label say it in words
						$isOpened  = ($row['status'] === 'opened');
						$stateText = ($isOpened === true) ? 'Opened, click to close' : 'Closed, click to reopen';
						?>
						<button
							type="button"
							class="icon"
							title="<?= Escape($stateText) ?>"
							aria-label="<?= Escape($stateText) ?>"
							data-action="toggleStatus"
							data-task-id="<?= Escape($row['taskId']) ?>">
							<i class="codicon <?= ($isOpened === true) ? 'codicon-issue-opened' : 'codicon-issue-closed' ?>"></i>
						</button>
					</td>
					<td class="invisible description"><?= Escape($row['description']) ?></td>
				</tr>
			<?php } ?>
		</table>
	<?php } ?>

	<?php if ($t['note'] !== '') { ?>
		<!--Nothing to list-->
		<div class="alignCenter topMargin smallerfont"><?= Escape($t['note']) ?></div>
	<?php } ?>

	<?php if ($t['totalTasks'] !== 0) { ?>
		<!--Navigation-->
		<?php [$firstShown, $lastShown] = PagerWindow($t['pageNumber'], $t['lastPage']); ?>
		<table class="topMargin smallerfont pager">
			<tr>
				<td class="largerfont"><?= PagerCell('◀◀', 1, ($t['pageNumber'] > 1)) ?></td>
				<td class="largerfont"><?= PagerCell('◀', $t['pageNumber'] - 1, ($t['pageNumber'] > 1)) ?></td>
				<?php for ($number = $firstShown; $number <= $lastShown; $number++) { ?>
					<?php if ($number === $t['pageNumber']) { ?>
						<td class="currentPage"><?= $number ?></td>
					<?php } else { ?>
						<td><?= PagerCell((string) $number, $number, true) ?></td>
					<?php } ?>
				<?php } ?>
				<td class="largerfont"><?= PagerCell('▶', $t['pageNumber'] + 1, ($t['pageNumber'] < $t['lastPage'])) ?></td>
				<td class="largerfont"><?= PagerCell('▶▶', $t['lastPage'], ($t['pageNumber'] < $t['lastPage'])) ?></td>
			</tr>
			<tr>
				<td class="alignCenter" colspan="7">
					Showing <?= Escape($t['taskFrom']) ?> - <?= Escape($t['taskTo']) ?> of <?= Escape($t['totalTasks']) ?> tasks
				</td>
			</tr>
		</table>
	<?php } ?>

	<!--Footer-->
	<p class="right rightPadding smallerfont">
		ssit · icons by <a href="https://github.com/microsoft/vscode-codicons">Codicons</a>, CC
		BY 4.0
	</p>
</body>

</html>

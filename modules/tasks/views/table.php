<?php
/**
 * Tasks table partial - the MX swap target.
 *
 * Rendered twice: once inside manage.php, and again as the entire response
 * body of tasks/move_up and tasks/move_down.
 *
 * The wrapping #tasks-table div lives here so that an outerHTML swap
 * replaces the whole block, arrows and pagination included.
 *
 * Expected data: rows, total_rows, current_page, lowest_priority,
 * highest_priority, csrf_token, pagination_data, per_page_options,
 * selected_per_page, search_query, search_column, search_active.
 */

// Sent with every arrow click. Carrying the page number means the response
// re-renders the slice of the list the user is actually looking at, and the
// search values keep any active filter in place.
$mx_vals = json_encode([
    'csrf_token' => $csrf_token,
    'page' => $current_page,
    'search_query' => $search_query,
    'search_column' => $search_column
]);
?>
<div id="tasks-table">

<?php if (empty($rows)): ?>
    <p>There are currently no records to display.</p>
<?php else: ?>
    <?php echo Modules::run('pagination/display', $pagination_data); ?>

    <div class="table-container">
        <table class="records-table">
            <thead>
                <tr>
                    <th colspan="4">
                        <div>
                            <div>&nbsp;</div>
                            <div>Records Per Page: <?php
                            $dropdown_attr['onchange'] = 'setPerPage()';
                            echo form_dropdown('per_page', $per_page_options, $selected_per_page, $dropdown_attr);
                            ?></div>
                        </div>
                    </th>
                </tr>
                <tr>
                    <th class="priority-col">Priority</th>
                    <th class="text-left">Task Title</th>
                    <th class="text-left">Complete</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row):
                    $row_priority = (int) $row->priority;

                    // Shared attributes for both arrows. The arrows are plain links,
                    // not buttons: the glyphs are triangles (&#9650; or &#9660;).
                    $move_attr = [
                        'class' => 'priority-arrow',
                        'mx-target' => '#tasks-table',
                        'mx-swap' => 'outerHTML',
                        'mx-vals' => $mx_vals
                    ];

                    $up_attr = $move_attr + [
                        'title' => 'Move up',
                        'aria-label' => 'Move '.$row->task_title.' up',
                        'mx-post' => 'tasks/move_up/'.$row->id.'/'.$current_page
                    ];

                    $down_attr = $move_attr + [
                        'title' => 'Move down',
                        'aria-label' => 'Move '.$row->task_title.' down',
                        'mx-post' => 'tasks/move_down/'.$row->id.'/'.$current_page
                    ];

                    // At the ends of the list the arrow is still drawn, but it is a
                    // plain span: there is no request to make, so none is offered.
                    $up_arrow = ($row_priority <= $lowest_priority)
                        ? '<span class="priority-arrow is-off" aria-hidden="true">&#9650;</span>'
                        : anchor('#', '&#9650;', $up_attr);

                    $down_arrow = ($row_priority >= $highest_priority)
                        ? '<span class="priority-arrow is-off" aria-hidden="true">&#9660;</span>'
                        : anchor('#', '&#9660;', $down_attr);

                    $link_attr = [
                        'mx-get' => 'tasks/show/'.$row->id,
                        'mx-select' => '.detail-grid',
                        'mx-build-modal' => json_encode([
                            'id' => 'record-preview-modal',
                            'width' => '640px',
                            'modalHeading' => 'Record Preview',
                            'modalFooter' => '<button class="alt" onclick="closeModal()">Cancel</button><button onclick="window.location.href=\''.BASE_URL.segment(1).'/show/'.$row->id.'\'">View Record</button>'
                        ])
                    ];
                    ?>
                    <tr>
                        <td class="priority-cell">
                            <span class="priority-number"><?= out((string) $row->priority) ?></span>
                            <span class="priority-arrows"><?= $up_arrow ?><?= $down_arrow ?></span>
                        </td>
                        <td><?= anchor('#', out($row->task_title), $link_attr) ?></td>
                        <td><?= out($row->complete) ?></td>
                        <td>
                            <div class="actions">
                                <a href="tasks/show/<?= $row->id ?>" class="button alt button-round"><i class="tg tg-eye"></i></a>
                                <a href="tasks/create/<?= $row->id ?>" class="button alt button-round"><i class="tg tg-pencil"></i></a>
                                <a href="tasks/delete_conf/<?= $row->id ?>" class="button alt button-round"><i class="tg tg-trash"></i></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php
    if (count($rows) > 9) {
        unset($pagination_data['include_showing_statement']);
        echo Modules::run('pagination/display', $pagination_data);
    }
    ?>
<?php endif; ?>

</div>

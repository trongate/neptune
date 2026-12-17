<?php
/**
 * Tasks Controller
 *
 * Manages task records with full CRUD operations and priority ordering.
 */
class Tasks extends Trongate {

    private int $default_limit = 20;
    private array $per_page_options = [10, 20, 50, 100];

    /**
     * Default entry point - redirects to manage page
     *
     * @return void
     */
    public function index(): void {
        redirect('tasks/manage');
    }

    /**
     * Display paginated list of tasks.
     *
     * Shows records in priority order with pagination controls. Includes
     * dropdown for selecting number of records per page.
     *
     * @return void
     */
    public function manage(): void {
        $this->trongate_security->make_sure_allowed();

        $page = max(1, segment(3, 'int'));
        $table_data = $this->get_table_data($page);

        $data = [
            'table_html' => $this->view('table', $table_data, true),
            'search_query' => $table_data['search_query'],
            'search_column' => $table_data['search_column'],
            'search_active' => $table_data['search_active'],
            'show_search_button' => ((count($table_data['rows']) > 9) || $table_data['search_active']),
            'view_module' => 'tasks',
            'view_file' => 'manage'
        ];

        $this->templates->admin($data);
    }

    /**
     * MX endpoint: move one task up one place.
     *
     * @return void
     */
    public function move_up(): void {
        $this->handle_move('up');
    }

    /**
     * MX endpoint: move one task down one place.
     *
     * @return void
     */
    public function move_down(): void {
        $this->handle_move('down');
    }

    /**
     * Shared body of the two move endpoints.
     *
     * The record id is segment 3 and the current page number is segment 4.
     * The page number is carried in the URL so the response can re-render the
     * same slice of the list the user is looking at.
     *
     * The response body is the refreshed table partial.
     *
     * @param string $direction 'up' or 'down'
     * @return void
     */
    private function handle_move(string $direction): void {
        $this->trongate_security->make_sure_allowed();

        // Performs the CSRF check and kills the request if the token is bad.
        if (!$this->validation->run()) {
            return;
        }

        $update_id = segment(3, 'int');

        if ($update_id > 0) {
            if ($direction === 'up') {
                $this->model->move_up($update_id);
            } else {
                $this->model->move_down($update_id);
            }
        }

        $page = max(1, segment(4, 'int'));

        http_response_code(200);
        $this->view('table', $this->get_table_data($page));
    }

    /**
     * Everything the table partial needs, for one page of results.
     *
     * Shared by the manage page and the move endpoints so the swapped markup
     * is identical to the markup that was already on screen.
     *
     * @param int $page Current page number
     * @return array
     */
    private function get_table_data(int $page): array {
        $page = max(1, $page);
        $limit = $this->get_limit();
        $offset = ($page - 1) * $limit;

        $filters = $this->get_search_filters();
        $search_query = $filters['search_query'];
        $search_column = $filters['search_column'];
        $search_active = ($search_query !== '');

        if ($search_active) {
            $total_rows = $this->model->count_search_results($search_query, $search_column);
            $rows = $this->model->search_records($search_query, $search_column, $limit, $offset);
        } else {
            $total_rows = $this->model->count_all();
            $rows = $this->model->fetch_records($limit, $offset);
        }

        $rows = $this->model->prepare_records_for_display($rows);
        $bounds = $this->model->get_priority_bounds();

        return [
            'rows' => $rows,
            'total_rows' => $total_rows,
            'current_page' => $page,
            'lowest_priority' => $bounds['min'],
            'highest_priority' => $bounds['max'],
            'csrf_token' => $this->get_csrf_token(),
            'pagination_data' => $this->get_pagination_data($total_rows, $limit, $search_query, $search_column),
            'per_page_options' => $this->per_page_options,
            'selected_per_page' => $this->get_selected_per_page(),
            'search_query' => $search_query,
            'search_column' => $search_column,
            'search_active' => $search_active
        ];
    }

    /**
     * Read and validate the active search filters.
     *
     * The manage page supplies filters through the query string; the move
     * endpoints receive the same values in mx-vals POST data.
     *
     * @return array{search_query: string, search_column: string}
     */
    private function get_search_filters(): array {
        $is_post = (REQUEST_TYPE === 'POST');
        $raw_query = $is_post ? post('search_query', true) : ($_GET['search_query'] ?? '');
        $raw_column = $is_post ? post('search_column', true) : ($_GET['search_column'] ?? '');

        $search_query = is_string($raw_query) ? $raw_query : '';
        $search_column = is_string($raw_column) ? $raw_column : '';

        $allowed_columns = $this->model->get_searchable_columns();
        if ($search_column !== '' && !in_array($search_column, $allowed_columns, true)) {
            $search_column = '';
        }

        return [
            'search_query' => $search_query,
            'search_column' => $search_column
        ];
    }

    /**
     * The session CSRF token, for non-form triggers.
     *
     * Forms get a hidden csrf_token input automatically from form_close().
     * The arrows are not inside a form, so the token is handed to them
     * through mx-vals instead. Same session key either way.
     *
     * @return string
     */
    private function get_csrf_token(): string {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION['csrf_token'];
    }

    /**
     * Display form for creating or editing a task.
     *
     * Shows form with appropriate headline and action URL.
     * Automatically repopulates form with submitted data on validation errors.
     *
     * @return void
     */
    public function create(): void {
        $this->trongate_security->make_sure_allowed();

        $update_id = segment(3, 'int');

        if ((REQUEST_TYPE === 'GET') && ($update_id > 0)) {
            $data = $this->model->get_data_from_db($update_id);
        } else {
            $data = $this->model->get_data_from_post();
        }

        // Add view-specific data
        $data['headline'] = ($update_id > 0) ? 'Update Task Record' : 'Create New Task Record';
        $data['cancel_url'] = ($update_id > 0) ? 'tasks/show/'.$update_id : 'tasks/manage';
        $data['form_location'] = 'tasks/submit/'.$update_id;
        $data['view_module'] = 'tasks';
        $data['view_file'] = 'create';
        $this->templates->admin($data);
    }

    /**
     * Handle form submission for creating/updating tasks.
     *
     * Validates input, converts checkbox data, and saves to database.
     * Includes automatic CSRF validation and proper checkbox conversion.
     *
     * @return void
     */
    public function submit(): void {
        $this->trongate_security->make_sure_allowed();

        $submit = post('submit', true);

        if ($submit === 'Submit') {
            $this->validation->set_rules('task_title', 'task title', 'required|min_length[2]|max_length[125]');

            if ($this->validation->run()) {
                $update_id = segment(3, 'int');
                $data = $this->model->get_data_from_post();

                if ($update_id > 0) {
                    $this->model->update_record($update_id, $data);
                    $flash_msg = 'Task updated successfully';
                    $finish_url = 'tasks/show/'.$update_id;
                } else {
                    $update_id = $this->model->create_new_record($data);
                    $flash_msg = 'Task created successfully';
                    $finish_url = 'tasks/manage';
                }

                set_flashdata($flash_msg);
                redirect($finish_url);
            } else {
                $this->create();
            }
        } else {
            redirect('tasks/manage');
        }
    }

    /**
     * Display detailed view of a single task.
     *
     * Shows all details with edit/delete options.
     * Automatically handles missing records with 404 page.
     *
     * @return void
     */
    public function show(): void {
        $this->trongate_security->make_sure_allowed();

        $update_id = segment(3, 'int');

        if ($update_id === 0) {
            redirect('tasks/manage');
        }

        // Fetch record and prepare for display.
        $data = $this->model->get_data_from_db($update_id, true);

        if ($data === false) {
            $this->not_found();
            return;
        }

        // Add additional view data
        $data['update_id'] = $update_id;
        $data['headline'] = 'Task Details';
        $data['back_url'] = $this->get_back_url();
        $data['view_module'] = 'tasks';
        $data['view_file'] = 'show';
        $this->templates->admin($data);
    }

    /**
     * Display confirmation page before deleting a task.
     *
     * Shows confirmation dialog with details to prevent accidental deletion.
     *
     * @return void
     */
    public function delete_conf(): void {
        $this->trongate_security->make_sure_allowed();

        $update_id = segment(3, 'int');

        if ($update_id === 0) {
            $this->not_found();
            return;
        }

        $data = $this->model->get_data_for_edit($update_id);

        if ($data === false) {
            $this->not_found();
            return;
        }

        $data['update_id'] = $update_id;
        $data['headline'] = 'Delete Task Record';
        $data['cancel_url'] = 'tasks/show/'.$update_id;
        $data['form_location'] = 'tasks/submit_delete/'.$update_id;
        $data['view_module'] = 'tasks';
        $data['view_file'] = 'delete_conf';
        $this->templates->admin($data);
    }

    /**
     * Handle task deletion after confirmation.
     *
     * Verifies confirmation and deletes record from database while
     * renumbering the remaining priorities.
     *
     * @return void
     */
    public function submit_delete(): void {
        $this->trongate_security->make_sure_allowed();

        // Performs the CSRF check and kills the request if the token is bad.
        if (!$this->validation->run()) {
            return;
        }

        $submit = post('submit', true);

        if ($submit === 'Yes - Delete Now') {
            $update_id = segment(3, 'int');

            if ($update_id === 0) {
                redirect('tasks/manage');
                return;
            }

            $record = $this->model->find_by_id($update_id);

            if ($record === false) {
                redirect('tasks/manage');
                return;
            }

            $this->model->delete_record($update_id);

            set_flashdata('The record was successfully deleted');
            redirect('tasks/manage');
        } else {
            redirect('tasks/manage');
        }
    }

    /**
     * Set number of records per page for pagination.
     *
     * Stores user preference in session for consistent pagination across requests.
     *
     * @return void
     */
    public function set_per_page(): void {
        $this->trongate_security->make_sure_allowed();

        $selected_index = segment(3, 'int');

        if (!isset($this->per_page_options[$selected_index])) {
            $selected_index = 1;
        }

        $_SESSION['selected_per_page'] = $selected_index;
        redirect('tasks/manage');
    }

    /**
     * Generate pagination configuration data.
     *
     * @param int    $total_rows    Total number of records
     * @param int    $limit         Number of records per page
     * @param string $search_query  The search query string
     * @param string $search_column The column being searched
     * @return array Pagination configuration for template
     */
    private function get_pagination_data(int $total_rows, int $limit, string $search_query = '', string $search_column = ''): array {
        $pagination_query = '';
        if ($search_query !== '') {
            $pagination_query = 'search_query=' . urlencode($search_query);
            if ($search_column !== '') {
                $pagination_query .= '&search_column=' . urlencode($search_column);
            }
        }

        return [
            'total_rows' => $total_rows,
            'limit' => $limit,
            'pagination_root' => 'tasks/manage',
            'pagination_query' => $pagination_query,
            'record_name_plural' => 'tasks',
            'include_showing_statement' => true
        ];
    }

    /**
     * Determine appropriate back URL for navigation.
     *
     * Uses previous URL if it was the manage page, otherwise defaults to manage.
     *
     * @return string URL for back button
     */
    private function get_back_url(): string {
        $previous_url = previous_url();
        if ($previous_url !== '' && strpos($previous_url, BASE_URL . 'tasks/manage') === 0) {
            return $previous_url;
        }
        return BASE_URL . 'tasks/manage';
    }

    /**
     * Display 404-style not found page for missing tasks.
     *
     * Shows user-friendly error message with navigation back.
     *
     * @return void
     */
    private function not_found(): void {
        $data = [
            'headline' => 'Task Not Found',
            'message' => 'The task you\'re looking for doesn\'t exist or has been deleted.',
            'back_url' => $this->get_back_url(),
            'back_label' => 'Go Back',
            'view_module' => 'tasks',
            'view_file' => 'not_found'
        ];
        $this->templates->admin($data);
    }

    /**
     * Get selected per-page index from session.
     *
     * @return int Index of selected per-page option
     */
    private function get_selected_per_page(): int {
        return $_SESSION['selected_per_page'] ?? 1;
    }

    /**
     * Get current pagination limit from session.
     *
     * @return int Number of records to display per page
     */
    private function get_limit(): int {
        if (isset($_SESSION['selected_per_page'])) {
            return $this->per_page_options[$_SESSION['selected_per_page']];
        }
        return $this->default_limit;
    }

    /**
     * Handle search form submission for filtering tasks.
     *
     * Preprocesses text parameters and triggers custom query filtering.
     *
     * @return void
     */
    public function submit_search(): void {
        $this->trongate_security->make_sure_allowed();

        $search_query = post('search_query', true);
        $search_column = post('search_column', true);

        // Validate column against known searchable columns.
        $allowed_columns = $this->model->get_searchable_columns();
        if ($search_column !== '' && !in_array($search_column, $allowed_columns, true)) {
            $search_column = '';
        }

        // Preprocess the query
        $search_query = trim($search_query);
        $search_query = preg_replace('/\s+/', ' ', $search_query);

        // Validate minimum 2 character length
        if (strlen($search_query) < 2) {
            set_flashdata('Search query must be at least 2 characters');
            redirect('tasks/manage');
        }

        redirect('tasks/manage?search_query=' . urlencode($search_query) . '&search_column=' . urlencode($search_column));
    }

    /**
     * Display the search modal form for filtering tasks.
     *
     * Renders a form with a search input and a dropdown of searchable columns.
     *
     * @return void
     */
    public function search_modal(): void {
        $this->trongate_security->make_sure_allowed();

        $data['view_module'] = 'tasks';
        $data['view_file'] = 'search_modal';
        $this->view('search_modal', $data);
    }
}

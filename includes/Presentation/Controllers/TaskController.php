<?php
/**
 * Task Controller
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified in form handlers; GET used for display only and sanitized.
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Presentation\Controllers;

use PersianOfficeAutomation\Application\DTO\TaskDTO;
use PersianOfficeAutomation\Application\Services\AttachmentUploadService;
use PersianOfficeAutomation\Application\Services\LetterAccessService;
use PersianOfficeAutomation\Application\Services\ProtectedUploadService;
use PersianOfficeAutomation\Application\Services\TaskAccessService;
use PersianOfficeAutomation\Application\Services\TaskService;
use PersianOfficeAutomation\Common\UserDirectory;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;
use PersianOfficeAutomation\Infrastructure\Repository\TaskRepository;

class TaskController {
    
    private $service;
    
    public function __construct() {
        $repository = new TaskRepository();
        $this->service = new TaskService($repository);
    }

    /**
     * Read task fields from the posted form. Caller verifies the nonce.
     *
     * phpcs:disable WordPress.Security.NonceVerification.Missing
     *
     * @return array<string, mixed>
     */
    private function readTaskForm(): array {
        $checklist = null;
        if ( isset( $_POST['checklist_items'] ) ) {
            $lines = preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( wp_unslash( $_POST['checklist_items'] ) ) );
            $items = [];
            foreach ( (array) $lines as $line ) {
                $line = trim( $line );
                if ( $line !== '' ) {
                    $items[] = [ 'text' => $line, 'checked' => false ];
                }
            }
            $checklist = $items ? wp_json_encode( $items ) : null;
        }

        return [
            'id' => isset($_POST['id']) ? absint($_POST['id']) : null,
            'parent_id' => ! empty($_POST['parent_id']) ? absint($_POST['parent_id']) : null,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            'description' => isset($_POST['description']) ? wp_kses_post(wp_unslash($_POST['description'])) : '',
            'correspondence_id' => ! empty($_POST['correspondence_id']) ? absint($_POST['correspondence_id']) : null,
            'assigned_to' => isset($_POST['assigned_to']) ? absint($_POST['assigned_to']) : 0,
            'priority' => isset($_POST['priority']) ? sanitize_key(wp_unslash($_POST['priority'])) : 'medium',
            'status' => isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : 'todo',
            'start_date' => isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '',
            'start_date_gregorian' => isset($_POST['start_date_gregorian']) ? sanitize_text_field(wp_unslash($_POST['start_date_gregorian'])) : '',
            'deadline' => isset($_POST['deadline']) ? sanitize_text_field(wp_unslash($_POST['deadline'])) : '',
            'deadline_gregorian' => isset($_POST['deadline_gregorian']) ? sanitize_text_field(wp_unslash($_POST['deadline_gregorian'])) : '',
            'estimated_time' => isset($_POST['estimated_time']) ? sanitize_text_field(wp_unslash($_POST['estimated_time'])) : 0,
            'category' => isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '',
            'is_recurring' => isset($_POST['is_recurring']) ? '1' : '',
            'recurrence_pattern' => isset($_POST['recurrence_pattern']) ? sanitize_key(wp_unslash($_POST['recurrence_pattern'])) : '',
            'checklist' => $checklist,
            'progress' => isset($_POST['progress']) ? absint($_POST['progress']) : 0,
            'tags' => isset($_POST['tags']) ? sanitize_text_field(wp_unslash($_POST['tags'])) : '',
        ];
    }

    /**
     * Only return dependency task IDs that exist and are visible to the current user.
     *
     * @return int[]
     */
    private function readDependencies(): array {
        if ( empty( $_POST['dependencies'] ) || ! is_array( $_POST['dependencies'] ) ) {
            return [];
        }
        $user_id = get_current_user_id();
        $ids     = array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['dependencies'] ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cast to int.
        $allowed = [];
        foreach ( $ids as $dep_id ) {
            $dep_task = $this->service->getTask( $dep_id );
            if ( TaskAccessService::canView( $dep_task, $user_id ) ) {
                $allowed[] = $dep_id;
            }
        }
        return $allowed;
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed>  $args
     */
    private function redirectWithErrors( array $errors, array $args ): void {
        set_transient( 'persian_oa_task_errors_' . get_current_user_id(), $errors, 60 );
        wp_safe_redirect( add_query_arg( array_merge( [ 'page' => 'persian-oa-tasks', 'error' => '1' ], $args ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * @return array<string, string>
     */
    private function takeErrors(): array {
        $key    = 'persian_oa_task_errors_' . get_current_user_id();
        $errors = get_transient( $key );
        delete_transient( $key );
        return is_array( $errors ) ? $errors : [];
    }

    /**
     * Assignee must be an office member; the parent task must be visible to the user.
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function validateRelations( array $data ): array {
        $errors  = [];
        $user_id = get_current_user_id();
        if ( ! empty( $data['assigned_to'] ) && ! UserDirectory::isOfficeUser( (int) $data['assigned_to'] ) ) {
            $errors['assigned_to'] = 'مسئول انتخاب‌شده عضو اتوماسیون نیست.';
        }
        if ( ! empty( $data['parent_id'] ) ) {
            $parent = $this->service->getTask( (int) $data['parent_id'] );
            if ( ! TaskAccessService::canView( $parent, $user_id ) || (int) $data['parent_id'] === (int) ( $data['id'] ?? 0 ) ) {
                $errors['parent_id'] = 'وظیفه والد نامعتبر است.';
            }
        }
        if ( ! empty( $data['correspondence_id'] ) ) {
            $letter = ( new CorrespondenceRepository() )->findById( (int) $data['correspondence_id'] );
            if ( ! LetterAccessService::canView( $letter, $user_id ) ) {
                $errors['correspondence_id'] = 'نامه مرتبط نامعتبر است یا به آن دسترسی ندارید.';
            }
        }
        return $errors;
    }
    
    /**
     * Handle create task form submission
     */
    public function handleCreate() {
        if ( ! current_user_can( 'persian_oa_create_tasks' ) ) {
            wp_die( 'شما مجوز ایجاد وظیفه ندارید.', '', [ 'response' => 403 ] );
        }
        if (!isset($_POST['persian_oa_task_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['persian_oa_task_nonce'])), 'persian_oa_create_task')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        $data = $this->readTaskForm();
        $data['id'] = null;
        $redirect_to = isset( $_POST['redirect_to'] ) ? sanitize_key( wp_unslash( $_POST['redirect_to'] ) ) : '';

        $errors = $this->validateRelations( $data );
        $result = empty( $errors ) ? $this->service->createTask( TaskDTO::fromRequest( $data ) ) : [ 'success' => false, 'errors' => $errors ];

        if ( empty( $result['success'] ) ) {
            $this->redirectWithErrors( (array) ( $result['errors'] ?? [ 'general' => 'خطا در ایجاد وظیفه.' ] ), [ 'action' => 'new' ] );
        }

        $this->service->setDependencies( (int) $result['id'], $this->readDependencies() );

        if ( $redirect_to === 'calendar' ) {
            wp_safe_redirect( add_query_arg( array( 'page' => 'persian-oa-calendar', 'message' => 'created' ), admin_url( 'admin.php' ) ) );
            exit;
        }
        wp_safe_redirect( add_query_arg( array( 'page' => 'persian-oa-tasks', 'action' => 'view', 'id' => (int) $result['id'] ), admin_url( 'admin.php' ) ) );
        exit;
    }
    
    /**
     * Handle edit task form submission
     */
    public function handleEdit() {
        if ( ! current_user_can( 'persian_oa_access_tasks' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
        }
        if (!isset($_POST['persian_oa_task_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['persian_oa_task_nonce'])), 'persian_oa_edit_task')) {
            wp_die('امنیت فرم تایید نشد.');
        }

        $data = $this->readTaskForm();
        $task = $data['id'] ? $this->service->getTask( (int) $data['id'] ) : null;
        if ( ! TaskAccessService::canEdit( $task, get_current_user_id() ) ) {
            wp_die( 'شما مجوز ویرایش این وظیفه را ندارید.', '', [ 'response' => 403 ] );
        }

        $errors = $this->validateRelations( $data );
        $result = empty( $errors ) ? $this->service->updateTask( (int) $data['id'], TaskDTO::fromRequest( $data ) ) : [ 'success' => false, 'errors' => $errors ];

        if ( empty( $result['success'] ) ) {
            $errors = (array) ( $result['errors'] ?? [ 'general' => $result['message'] ?? 'خطا در ویرایش وظیفه.' ] );
            $this->redirectWithErrors( $errors, [ 'action' => 'edit', 'id' => (int) $data['id'] ] );
        }

        $this->service->setDependencies( (int) $data['id'], array_diff( $this->readDependencies(), [ (int) $data['id'] ] ) );

        wp_safe_redirect( add_query_arg( array( 'page' => 'persian-oa-tasks', 'action' => 'view', 'id' => (int) $data['id'] ), admin_url( 'admin.php' ) ) );
        exit;
    }
    
    /**
     * Render Task List (Kanban or List). GET params for display only; nonce not required for read.
     */
    public function renderList() {
        if ( ! current_user_can( 'persian_oa_access_tasks' ) ) {
            wp_die( 'شما مجوز دسترسی به این بخش را ندارید.', '', [ 'response' => 403 ] );
        }
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        $get_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        if ( $action === 'view' && $get_id ) {
            $this->renderDetails( $get_id );
            return;
        }
        if ( $action === 'edit' && $get_id ) {
            $this->renderEdit( $get_id );
            return;
        }
        if ( $action === 'new' ) {
            $this->renderCreate();
            return;
        }

        $current_user_id = get_current_user_id();
        $is_admin        = current_user_can( 'persian_oa_manage_tasks' ) || current_user_can( 'manage_options' );
        $has_team        = ! empty( TaskAccessService::subordinateIds( $current_user_id ) );

        $view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'kanban';
        $filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : 'my_tasks';
        if ( ! in_array( $view, [ 'kanban', 'list' ], true ) ) {
            $view = 'kanban';
        }
        $allowed_filters = [ 'my_tasks', 'assigned_by_me' ];
        if ( $has_team ) {
            $allowed_filters[] = 'team';
        }
        if ( $is_admin ) {
            $allowed_filters[] = 'all';
        }
        if ( ! in_array( $filter, $allowed_filters, true ) ) {
            $filter = 'my_tasks';
        }

        $task_list_filter = $filter;
        $task_filters     = [
            'my_tasks'       => '📥 وظایف من',
            'assigned_by_me' => '📤 محول شده توسط من',
        ];
        if ( $has_team ) {
            $task_filters['team'] = '👥 وظایف تیم من';
        }
        if ( $is_admin ) {
            $task_filters['all'] = '🗂️ همه وظایف';
        }

        switch ( $filter ) {
            case 'assigned_by_me':
                $tasks = $this->service->getCreatedTasks( $current_user_id );
                break;
            case 'team':
                $tasks = $this->service->getTeamTasks( $current_user_id );
                break;
            case 'all':
                $tasks = $this->service->getAllTasks();
                break;
            default:
                $tasks = $this->service->getUserTasks( $current_user_id );
        }
        
        if ($view === 'kanban') {
            require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/tasks/kanban.php';
        } else {
            require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/tasks/list.php';
        }
    }
    
    /**
     * Render Create Task Form
     */
    public function renderCreate() {
        if ( ! current_user_can( 'persian_oa_create_tasks' ) ) {
            wp_die( 'شما مجوز ایجاد وظیفه ندارید.', '', [ 'response' => 403 ] );
        }
        $user_id         = get_current_user_id();
        $users           = UserDirectory::officeUsers();
        $errors          = $this->takeErrors();
        $prefill_parent  = isset( $_GET['parent_id'] ) ? absint( $_GET['parent_id'] ) : 0;
        $prefill_status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'todo';
        $prefill_letter  = isset( $_GET['correspondence_id'] ) ? absint( $_GET['correspondence_id'] ) : 0;
        if ( ! in_array( $prefill_status, [ 'todo', 'in_progress', 'review', 'completed' ], true ) ) {
            $prefill_status = 'todo';
        }
        if ( $prefill_parent && ! TaskAccessService::canView( $this->service->getTask( $prefill_parent ), $user_id ) ) {
            $prefill_parent = 0;
        }
        if ( $prefill_letter && ! LetterAccessService::canView( ( new CorrespondenceRepository() )->findById( $prefill_letter ), $user_id ) ) {
            $prefill_letter = 0;
        }
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/tasks/create.php';
    }

    /**
     * Render Edit Task Form
     */
    public function renderEdit($id) {
        $task = $this->service->getTask($id);
        if ( ! $task ) {
            echo '<div class="notice notice-error"><p>وظیفه یافت نشد.</p></div>';
            return;
        }
        if ( ! TaskAccessService::canEdit( $task, get_current_user_id() ) ) {
            wp_die( 'شما مجوز ویرایش این وظیفه را ندارید.', '', [ 'response' => 403 ] );
        }
        $users  = UserDirectory::officeUsers();
        $errors = $this->takeErrors();
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/tasks/edit.php';
    }

    /**
     * Render Task Details
     */
    public function renderDetails($id) {
        $task = $this->service->getTask($id);
        if ( ! $task ) {
            echo '<div class="notice notice-error"><p>وظیفه یافت نشد.</p></div>';
            return;
        }
        $user_id = get_current_user_id();
        if ( ! TaskAccessService::canView( $task, $user_id ) ) {
            wp_die( 'شما مجوز مشاهده این وظیفه را ندارید.', '', [ 'response' => 403 ] );
        }

        $comments     = $this->service->getComments($id);
        $logs         = $this->service->getTaskLogs($id);
        $timeLogs     = $this->service->getTaskTimeLogs($id);
        $subtasks     = array_filter( $this->service->getSubtasks($id), static function ( $sub ) use ( $user_id ) {
            return TaskAccessService::canView( $sub, $user_id );
        } );
        $dependencies = array_values(
            array_filter(
                $this->service->getDependencies( $id ),
                function ( $dep ) use ( $user_id ) {
                    $dep_id = isset( $dep['dependency_id'] ) ? (int) $dep['dependency_id'] : 0;
                    return $dep_id > 0 && TaskAccessService::canView( $this->service->getTask( $dep_id ), $user_id );
                }
            )
        );
        $can_edit       = TaskAccessService::canEdit( $task, $user_id );
        $can_delete     = TaskAccessService::canDelete( $task, $user_id );
        $related_letter = $task->getCorrespondenceId() ? ( new CorrespondenceRepository() )->findById( (int) $task->getCorrespondenceId() ) : null;
        if ( $related_letter && ! LetterAccessService::canView( $related_letter, $user_id ) ) {
            $related_letter = null;
        }
        
        require_once PERSIAN_OA_PLUGIN_DIR . 'includes/Presentation/Views/tasks/view.php';
    }

    // AJAX Handlers

    /**
     * Load the posted task and enforce the given permission ('work' or 'edit').
     *
     * @return \PersianOfficeAutomation\Domain\Entity\Task
     */
    private function ajaxTask( string $permission ) {
        check_ajax_referer( 'persian_oa_task_nonce', 'nonce' );
        if ( ! current_user_can( 'persian_oa_access_tasks' ) ) {
            wp_send_json( [ 'success' => false, 'message' => 'شما مجوز دسترسی به بخش وظایف را ندارید.' ] );
        }
        $taskId = isset( $_POST['task_id'] ) ? absint( $_POST['task_id'] ) : 0;
        $task   = $taskId ? $this->service->getTask( $taskId ) : null;
        $userId = get_current_user_id();
        $ok     = $permission === 'edit' ? TaskAccessService::canEdit( $task, $userId ) : TaskAccessService::canWork( $task, $userId );
        if ( ! $ok ) {
            wp_send_json( [ 'success' => false, 'message' => 'شما مجوز این عملیات را ندارید.' ] );
        }
        return $task;
    }

    public function ajaxUpdateStatus() {
        $task   = $this->ajaxTask( 'work' );
        $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        if ( ! in_array( $status, [ 'todo', 'in_progress', 'review', 'completed' ], true ) ) {
            wp_send_json( [ 'success' => false, 'message' => 'وضعیت نامعتبر است.' ] );
        }
        wp_send_json( $this->service->updateStatus( (int) $task->getId(), $status ) );
    }

    public function ajaxAddComment() {
        $task    = $this->ajaxTask( 'work' );
        $comment = isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : '';

        $upload = AttachmentUploadService::fromRequest( 'attachment', ProtectedUploadService::CONTEXT_TASKS );
        if ( $upload['error'] !== '' ) {
            wp_send_json( [ 'success' => false, 'message' => $upload['error'] ] );
        }
        $path = ! empty( $upload['attachments'] ) ? (string) $upload['attachments'][0]['path'] : null;
        if ( $comment === '' && ! $path ) {
            wp_send_json( [ 'success' => false, 'message' => 'متن نظر یا فایل پیوست را وارد کنید.' ] );
        }

        wp_send_json( $this->service->addComment( (int) $task->getId(), $comment, $path ) );
    }

    /**
     * Expects date (Gregorian Y-m-d) + start/end (H:i), as produced by the time-log modal.
     */
    public function ajaxAddTimeLog() {
        $task        = $this->ajaxTask( 'work' );
        $date        = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
        $start       = isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( $_POST['start'] ) ) : '';
        $end         = isset( $_POST['end'] ) ? sanitize_text_field( wp_unslash( $_POST['end'] ) ) : '';
        $description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{2}:\d{2}$/', $start ) || ! preg_match( '/^\d{2}:\d{2}$/', $end ) ) {
            wp_send_json( [ 'success' => false, 'message' => 'تاریخ و ساعت شروع و پایان را کامل وارد کنید.' ] );
        }

        wp_send_json( $this->service->addTimeLog( (int) $task->getId(), $date . ' ' . $start . ':00', $date . ' ' . $end . ':00', $description ) );
    }

    public function ajaxUpdateChecklist() {
        $task      = $this->ajaxTask( 'work' );
        $raw       = isset( $_POST['checklist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['checklist'] ) ) : '';
        $decoded   = json_decode( $raw, true );
        $checklist = [];
        foreach ( is_array( $decoded ) ? $decoded : [] as $item ) {
            $text = isset( $item['text'] ) ? sanitize_text_field( (string) $item['text'] ) : '';
            if ( $text !== '' ) {
                $checklist[] = [ 'text' => $text, 'checked' => ! empty( $item['checked'] ) ];
            }
        }
        wp_send_json( $this->service->updateChecklist( (int) $task->getId(), wp_json_encode( $checklist ) ) );
    }

    public function ajaxDelete() {
        $task = $this->ajaxTask( 'edit' );
        wp_send_json( $this->service->deleteTask( (int) $task->getId() ) );
    }
    
    public function ajaxUpdateDescription() {
        $task        = $this->ajaxTask( 'edit' );
        $description = isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '';
        wp_send_json( $this->service->updateDescription( (int) $task->getId(), $description ) );
    }
}

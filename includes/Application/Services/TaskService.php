<?php
/**
 * Task Service
 * 
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Domain\Entity\Task;
use PersianOfficeAutomation\Domain\Repository\TaskRepositoryInterface;
use PersianOfficeAutomation\Application\DTO\TaskDTO;
use PersianOfficeAutomation\Common\JalaliDate;

class TaskService {
    
    private $repository;
    
    public function __construct(TaskRepositoryInterface $repository) {
        $this->repository = $repository;
    }
    
    /**
     * Create new task
     */
    public function createTask(TaskDTO $dto) {
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        $task = new Task();
        $task->setParentId($dto->parentId);
        $task->setTitle($dto->title);
        $task->setDescription($dto->description);
        $task->setCorrespondenceId($dto->correspondenceId);
        $task->setAssignedTo($dto->assignedTo);
        $task->setAssignedBy(get_current_user_id());
        $task->setPriority($dto->priority);
        $task->setStatus($dto->status);
        $task->setEstimatedTime($dto->estimatedTime);
        $task->setCategory($dto->category);
        $task->setIsRecurring($dto->isRecurring ? 1 : 0);
        $task->setRecurrencePattern($dto->recurrencePattern);
        
        // Date handling
        if (!empty($dto->startDateGregorian)) {
            $task->setStartDate($dto->startDateGregorian);
        } elseif (!empty($dto->startDate)) {
            $task->setStartDate(JalaliDate::jalaliToGregorianString($dto->startDate));
        } else {
            $task->setStartDate(null);
        }

        if (!empty($dto->deadlineGregorian)) {
            $task->setDeadline($dto->deadlineGregorian);
        } elseif (!empty($dto->deadline)) {
            $task->setDeadline(JalaliDate::jalaliToGregorianString($dto->deadline));
        }
        
        $task->setChecklist($dto->checklist);
        $task->setProgress($dto->progress);
        if ( $dto->status === 'completed' ) {
            $task->setCompletedAt( current_time( 'mysql' ) );
            $task->setProgress( 100 );
        }
        $task->setTags($dto->tags);
        
        $id = $this->repository->save($task);
        
        if ($id) {
            // Log creation
            $this->repository->addLog($id, get_current_user_id(), 'create', 'وظیفه ایجاد شد');
            
            if ( (int) $task->getAssignedTo() !== get_current_user_id() ) {
                NotificationService::create(
                    (int) $task->getAssignedTo(),
                    NotificationService::TYPE_TASK_ASSIGNED,
                    'وظیفه جدید',
                    'وظیفه «' . $task->getTitle() . '» به شما اختصاص داده شد.',
                    'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
                );
            }
            return ['success' => true, 'id' => $id, 'message' => 'وظیفه با موفقیت ایجاد شد.'];
        }
        
        return ['success' => false, 'errors' => ['general' => 'خطا در ایجاد وظیفه.']];
    }
    
    /**
     * Update existing task
     */
    public function updateTask($id, TaskDTO $dto) {
        $task = $this->repository->findById($id);
        if (!$task) {
            return ['success' => false, 'message' => 'وظیفه یافت نشد.'];
        }

        // Validate DTO
        $errors = $dto->validate();
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }
        
        $previousAssignee = (int) $task->getAssignedTo();
        $previousStatus = (string) $task->getStatus();
        $task->setTitle($dto->title);
        $task->setDescription($dto->description);
        $task->setPriority($dto->priority);
        $task->setAssignedTo($dto->assignedTo);
        $task->setTags($dto->tags);
        $task->setCategory($dto->category);
        $task->setEstimatedTime($dto->estimatedTime);
        $task->setParentId($dto->parentId);
        $task->setCorrespondenceId($dto->correspondenceId);
        $task->setIsRecurring($dto->isRecurring ? 1 : 0);
        $task->setRecurrencePattern($dto->recurrencePattern);
        if ( ! empty( $dto->status ) ) {
            if ( in_array( $dto->status, [ 'completed', 'review' ], true ) && $dto->status !== $previousStatus ) {
                $deps = $this->repository->getDependencies( $id );
                foreach ( $deps as $dep ) {
                    if ( ( $dep['dependency_status'] ?? '' ) !== 'completed' ) {
                        return [
                            'success' => false,
                            'message' => 'امکان تکمیل این وظیفه تا زمان تکمیل وظیفه وابسته («' . ( $dep['dependency_title'] ?? '' ) . '») وجود ندارد.',
                        ];
                    }
                }
            }
            $task->setStatus( $dto->status );
            if ( $dto->status === 'completed' && ! $task->getCompletedAt() ) {
                $task->setCompletedAt( current_time( 'mysql' ) );
                $task->setProgress( 100 );
            } elseif ( $dto->status !== 'completed' ) {
                $task->setCompletedAt( null );
                if ( $previousStatus === 'completed' ) {
                    $checklist = json_decode( (string) $task->getChecklist(), true );
                    if ( ! empty( $checklist ) && is_array( $checklist ) ) {
                        $doneCount = count( array_filter( $checklist, static function ( $item ) {
                            return ! empty( $item['checked'] );
                        } ) );
                        $task->setProgress( (int) round( ( $doneCount / count( $checklist ) ) * 100 ) );
                    } else {
                        $task->setProgress( 0 );
                    }
                }
            }
        }
        
        // Date handling
        if (!empty($dto->deadlineGregorian)) {
            $task->setDeadline($dto->deadlineGregorian);
        } elseif (!empty($dto->deadline)) {
            $task->setDeadline(JalaliDate::jalaliToGregorianString($dto->deadline));
        } else {
            $task->setDeadline(null);
        }

        if (!empty($dto->startDateGregorian)) {
            $task->setStartDate($dto->startDateGregorian);
        } elseif (!empty($dto->startDate)) {
            $task->setStartDate(JalaliDate::jalaliToGregorianString($dto->startDate));
        } else {
            $task->setStartDate(null);
        }
        
        $result = $this->repository->update($task);
        
        if ($result) {
            $this->repository->addLog($id, get_current_user_id(), 'update', 'ویرایش اطلاعات وظیفه');
            if ( $task->getStatus() === 'completed' && $previousStatus !== 'completed' ) {
                $this->repository->addLog( $id, get_current_user_id(), 'complete', 'تکمیل وظیفه' );
                if ( (int) $task->getAssignedBy() > 0 && (int) $task->getAssignedBy() !== get_current_user_id() ) {
                    NotificationService::create(
                        (int) $task->getAssignedBy(),
                        NotificationService::TYPE_TASK_COMPLETED,
                        'تکمیل وظیفه',
                        'وظیفه «' . $task->getTitle() . '» تکمیل شد.',
                        'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
                    );
                }
            }
            $newAssignee = (int) $task->getAssignedTo();
            if ( $newAssignee !== $previousAssignee && $newAssignee !== get_current_user_id() ) {
                NotificationService::create(
                    $newAssignee,
                    NotificationService::TYPE_TASK_ASSIGNED,
                    'وظیفه جدید',
                    'وظیفه «' . $task->getTitle() . '» به شما اختصاص داده شد.',
                    'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
                );
            }
            return ['success' => true, 'message' => 'وظیفه با موفقیت ویرایش شد.'];
        }
        
        return ['success' => false, 'message' => 'خطا در ویرایش وظیفه.'];
    }

    /**
     * Update checklist
     */
    public function updateChecklist($taskId, $checklist) {
        $task = $this->repository->findById($taskId);
        if (!$task) return ['success' => false];

        $task->setChecklist($checklist);
        $items = json_decode( (string) $checklist, true );
        if ( $task->getStatus() !== 'completed' ) {
            if ( is_array( $items ) && count( $items ) > 0 ) {
                $done = count( array_filter( $items, static function ( $item ) {
                    return ! empty( $item['checked'] );
                } ) );
                $task->setProgress( (int) round( $done / count( $items ) * 100 ) );
            } else {
                $task->setProgress( 0 );
            }
        }
        $this->repository->update($task);
        return ['success' => true, 'progress' => (int) $task->getProgress()];
    }
    
    /**
     * Update task status
     */
    public function updateStatus($id, $status, $progress = null) {
        $task = $this->repository->findById($id);
        if (!$task) {
            return ['success' => false, 'message' => 'وظیفه یافت نشد.'];
        }
        
        $oldStatus = $task->getStatus();
        if ($oldStatus !== $status) {
            if ( in_array( $status, [ 'completed', 'review' ], true ) ) {
                foreach ( $this->repository->getDependencies( $id ) as $dep ) {
                    if ( ( $dep['dependency_status'] ?? '' ) !== 'completed' && ( $dep['dependency_status'] ?? '' ) !== 'done' ) {
                        return [ 'success' => false, 'message' => 'ابتدا وظایف وابسته باید تکمیل شوند: ' . ( $dep['dependency_title'] ?? '' ) ];
                    }
                }
            }
            $task->setStatus($status);
            $this->repository->addLog($id, get_current_user_id(), 'status_change', "تغییر وضعیت از $oldStatus به $status");
        }
        
        if ($progress !== null) {
            $task->setProgress($progress);
        }
        
        if ( $status === 'completed' ) {
            if ( ! $task->getCompletedAt() ) {
                $task->setCompletedAt( current_time( 'mysql' ) );
            }
            $task->setProgress( 100 );
            if ( $oldStatus !== 'completed' ) {
                $this->repository->addLog( $id, get_current_user_id(), 'complete', 'وظیفه تکمیل شد' );
            }
        } elseif ( $oldStatus === 'completed' ) {
            $task->setCompletedAt( null );
            if ( $progress === null ) {
                $items = json_decode( (string) $task->getChecklist(), true );
                if ( is_array( $items ) && count( $items ) > 0 ) {
                    $done = count( array_filter( $items, static function ( $item ) {
                        return ! empty( $item['checked'] );
                    } ) );
                    $task->setProgress( (int) round( $done / count( $items ) * 100 ) );
                } else {
                    $task->setProgress( $status === 'todo' ? 0 : 50 );
                }
            }
        }
        
        $this->repository->update($task);

        if ( $status === 'completed' && (int) $task->getAssignedBy() && (int) $task->getAssignedBy() !== get_current_user_id() ) {
            NotificationService::create(
                (int) $task->getAssignedBy(),
                NotificationService::TYPE_TASK_COMPLETED,
                'وظیفه تکمیل شد',
                'وظیفه «' . $task->getTitle() . '» تکمیل شد.',
                'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $id
            );
        }
        
        return ['success' => true, 'message' => 'وضعیت وظیفه بروز شد.'];
    }

    public function addDependency( $taskId, $dependencyId ) {
        $taskId       = (int) $taskId;
        $dependencyId = (int) $dependencyId;
        if ( $taskId <= 0 || $dependencyId <= 0 || $taskId === $dependencyId ) {
            return [ 'success' => false, 'message' => 'وابستگی نامعتبر است.' ];
        }
        $ok = $this->repository->addDependency( $taskId, $dependencyId );
        return $ok ? [ 'success' => true ] : [ 'success' => false, 'message' => 'خطا در ثبت وابستگی.' ];
    }

    public function getDependencies( $taskId ) {
        return $this->repository->getDependencies( $taskId );
    }

    /**
     * Add comment to task
     */
    /**
     * @param string|null $attachmentPath Absolute path of a file already stored in protected uploads.
     */
    public function addComment($taskId, $comment, $attachmentPath = null) {
        $task = $this->repository->findById( $taskId );
        if ( ! $task ) {
            return [ 'success' => false, 'message' => 'وظیفه یافت نشد.' ];
        }
        $result = $this->repository->addComment($taskId, get_current_user_id(), $comment, $attachmentPath ?: null);
        if ($result) {
            $this->repository->addLog( $taskId, get_current_user_id(), 'comment', $attachmentPath ? 'نظر همراه با پیوست ثبت شد' : 'نظر جدید ثبت شد' );
            $author = wp_get_current_user();
            foreach ( array_unique( [ (int) $task->getAssignedTo(), (int) $task->getAssignedBy() ] ) as $uid ) {
                if ( $uid > 0 && $uid !== get_current_user_id() ) {
                    NotificationService::create(
                        $uid,
                        NotificationService::TYPE_COMMENT,
                        'نظر جدید روی وظیفه',
                        $author->display_name . ' روی وظیفه «' . $task->getTitle() . '» نظر داد.',
                        'admin.php?page=persian-oa-tasks&action=view&id=' . (int) $taskId
                    );
                }
            }
            return ['success' => true, 'message' => 'نظر ثبت شد.'];
        }
        return ['success' => false, 'message' => 'خطا در ثبت نظر.'];
    }

    /**
     * Get task comments
     */
    public function getComments($taskId) {
        return $this->repository->getComments($taskId);
    }

    /**
     * Add time log
     */
    /**
     * @param string $startTime Local datetime (Y-m-d H:i[:s]).
     * @param string $endTime   Local datetime (Y-m-d H:i[:s]).
     */
    public function addTimeLog($taskId, $startTime, $endTime, $description = null) {
        try {
            $tz    = wp_timezone();
            $start = new \DateTimeImmutable( (string) $startTime, $tz );
            $end   = new \DateTimeImmutable( (string) $endTime, $tz );
        } catch ( \Exception $e ) {
            return [ 'success' => false, 'message' => 'تاریخ یا ساعت نامعتبر است.' ];
        }
        $diff = $end->getTimestamp() - $start->getTimestamp();
        if ( $diff <= 0 ) {
            return [ 'success' => false, 'message' => 'زمان پایان باید بعد از زمان شروع باشد.' ];
        }
        if ( $diff > DAY_IN_SECONDS ) {
            return [ 'success' => false, 'message' => 'هر ثبت زمان حداکثر ۲۴ ساعت می‌تواند باشد.' ];
        }
        $duration  = (int) round( $diff / 60 ); // minutes
        $startTime = $start->format( 'Y-m-d H:i:s' );
        $endTime   = $end->format( 'Y-m-d H:i:s' );

        $result = $this->repository->addTimeLog($taskId, get_current_user_id(), $startTime, $endTime, $duration, $description);
        
        if ($result) {
            // Update total spent time on task
            $task = $this->repository->findById($taskId);
            $currentSpent = $task->getSpentTime() ?? 0;
            $task->setSpentTime($currentSpent + $duration);
            $this->repository->update($task);

            return ['success' => true, 'message' => 'زمان کار ثبت شد.'];
        }
        return ['success' => false, 'message' => 'خطا در ثبت زمان.'];
    }
    
    /**
     * Get user tasks
     */
    public function getUserTasks($userId) {
        return $this->repository->findByAssignee($userId);
    }
    
    /**
     * Get tasks created by user
     */
    public function getCreatedTasks($userId) {
        return $this->repository->findByCreator($userId);
    }
    
    public function getTask($id) {
        return $this->repository->findById($id);
    }

    public function getTaskLogs($id) {
        return $this->repository->getLogs($id);
    }

    public function getTaskTimeLogs($id) {
        return $this->repository->getTimeLogs($id);
    }

    public function getSubtasks($parentId) {
        return $this->repository->findSubtasks($parentId);
    }

    /**
     * Delete task
     */
    public function deleteTask($id) {
        foreach ( $this->repository->getCommentAttachmentPaths( $id ) as $path ) {
            AttachmentUploadService::deleteStoredFile( (string) $path );
        }
        $result = $this->repository->delete($id);
        if ($result !== false) {
            return ['success' => true, 'message' => 'وظیفه حذف شد.'];
        }
        return ['success' => false, 'message' => 'خطا در حذف وظیفه.'];
    }

    /**
     * Replace the task's dependency list.
     *
     * @param int[] $dependencyIds
     */
    public function setDependencies( $taskId, array $dependencyIds ) {
        $this->repository->removeDependencies( $taskId );
        foreach ( array_unique( array_map( 'intval', $dependencyIds ) ) as $depId ) {
            $this->addDependency( (int) $taskId, $depId );
        }
    }

    /**
     * Tasks assigned to the user's direct reports (org chart).
     */
    public function getTeamTasks( $managerId ) {
        return $this->repository->findByAssignees( TaskAccessService::subordinateIds( (int) $managerId ) );
    }

    public function getAllTasks( $limit = 300 ) {
        return $this->repository->findAll( $limit );
    }

    /**
     * Update task description
     */
    public function updateDescription($id, $description) {
        $task = $this->repository->findById($id);
        if (!$task) {
            return ['success' => false, 'message' => 'وظیفه یافت نشد.'];
        }
        
        $task->setDescription($description);
        $result = $this->repository->update($task);
        
        if ($result) {
            $this->repository->addLog($id, get_current_user_id(), 'update', 'ویرایش توضیحات');
            return ['success' => true, 'message' => 'توضیحات به‌روز شد.'];
        }
        
        return ['success' => false, 'message' => 'خطا در ویرایش توضیحات.'];
    }
}

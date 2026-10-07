<?php
/**
 * Task DTO
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Application\DTO;

use PersianOfficeAutomation\Common\JalaliDate;

class TaskDTO {
    
    public $id;
    public $parentId;
    public $title;
    public $description;
    public $correspondenceId;
    public $assignedTo;
    public $priority = 'medium';
    public $status = 'todo';
    public $startDate;
    public $startDateGregorian;
    public $deadline;
    public $deadlineGregorian;
    public $estimatedTime = 0; // minutes
    public $category;
    public $isRecurring = false;
    public $recurrencePattern;
    public $checklist;
    public $progress = 0;
    public $tags;
    
    /**
     * Create DTO from request data
     */
    public static function fromRequest($data) {
        $dto = new self();
        
        $dto->id = isset($data['id']) ? intval($data['id']) : null;
        $dto->parentId = isset($data['parent_id']) ? intval($data['parent_id']) : null;
        $dto->title = isset($data['title']) ? sanitize_text_field($data['title']) : '';
        $dto->description = isset($data['description']) ? wp_kses_post($data['description']) : '';
        $dto->correspondenceId = isset($data['correspondence_id']) ? intval($data['correspondence_id']) : null;
        $dto->assignedTo = isset($data['assigned_to']) ? intval($data['assigned_to']) : null;
        $dto->priority = isset($data['priority']) ? sanitize_text_field($data['priority']) : 'medium';
        $dto->status = isset($data['status']) ? sanitize_text_field($data['status']) : 'todo';
        
        $dto->startDate = isset($data['start_date']) ? sanitize_text_field($data['start_date']) : '';
        $dto->startDateGregorian = isset($data['start_date_gregorian']) ? sanitize_text_field($data['start_date_gregorian']) : '';
        
        $dto->deadline = isset($data['deadline']) ? sanitize_text_field($data['deadline']) : '';
        $dto->deadlineGregorian = isset($data['deadline_gregorian']) ? sanitize_text_field($data['deadline_gregorian']) : '';
        
        // Entered in hours (e.g. 1.5), stored in minutes.
        $dto->estimatedTime = isset($data['estimated_time']) ? (int) round( max( 0, floatval( $data['estimated_time'] ) ) * 60 ) : 0;
        $dto->category = isset($data['category']) ? sanitize_text_field($data['category']) : '';
        
        $dto->isRecurring = !empty($data['is_recurring']);
        $dto->recurrencePattern = isset($data['recurrence_pattern']) ? sanitize_text_field($data['recurrence_pattern']) : '';
        
        // Checklist handled as JSON string or array
        // If coming from $_POST, it might be raw array or json string depending on form
        if (isset($data['checklist'])) {
            if (is_array($data['checklist'])) {
                // Sanitize array items if needed?
                // For now, wp_json_encode handles it.
                $dto->checklist = wp_json_encode($data['checklist']);
            } else {
                $dto->checklist = sanitize_text_field($data['checklist']);
            }
        } else {
            $dto->checklist = null;
        }
        
        $dto->progress = isset($data['progress']) ? intval($data['progress']) : 0;
        $dto->tags = isset($data['tags']) ? sanitize_text_field($data['tags']) : '';
        
        return $dto;
    }
    
    /**
     * Validate DTO
     */
    public function validate() {
        $errors = [];
        
        if (empty($this->title)) {
            $errors['title'] = 'عنوان وظیفه الزامی است.';
        }
        
        if (empty($this->assignedTo)) {
            $errors['assigned_to'] = 'مسئول انجام کار الزامی است.';
        }

        if ( ! in_array( $this->status, [ 'todo', 'in_progress', 'review', 'completed' ], true ) ) {
            $errors['status'] = 'وضعیت وظیفه نامعتبر است.';
        }

        if ( ! in_array( $this->priority, [ 'low', 'medium', 'high', 'urgent' ], true ) ) {
            $errors['priority'] = 'اولویت وظیفه نامعتبر است.';
        }
        
        return $errors;
    }
}

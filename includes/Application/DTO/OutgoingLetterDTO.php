<?php
/**
 * Outgoing Letter DTO
 * 
 * @package OfficeAutomation
 */

namespace PersianOfficeAutomation\Application\DTO;

use PersianOfficeAutomation\Common\JalaliDate;

class OutgoingLetterDTO {

    const DELIVERY_METHODS = [
        'post'     => 'پست',
        'courier'  => 'پیک',
        'fax'      => 'فکس',
        'email'    => 'ایمیل',
        'in_person'=> 'تحویل حضوری',
        'portal'   => 'سامانه الکترونیکی',
    ];
    
    public $id;
    public $secretariatId = 0;
    public $number;
    public $letterDate;
    public $letterDateGregorian;
    public $recipient; // External recipient name
    public $signer; // Internal user ID
    public $subject;
    public $content;
    public $priority = 'normal';
    public $confidentiality = 'normal';
    public $status = 'draft';
    public $notes;
    public $referenceNumber = '';
    /** @var int[] */
    public $ccRecipients = [];
    public $deliveryMethod = '';
    public $sentAt = '';
    public $sentAtGregorian = '';
    public $attachments = [];
    
    /**
     * Create DTO from request data
     */
    public static function fromRequest($data) {
        $dto = new self();
        
        $dto->id = isset($data['id']) ? intval($data['id']) : null;
        $dto->secretariatId = isset($data['secretariat_id']) ? absint($data['secretariat_id']) : 0;
        
        $number = isset($data['letter_number']) ? JalaliDate::toEnglishNumbers($data['letter_number']) : '';
        $dto->number = sanitize_text_field($number);
        
        $dto->letterDate = isset($data['letter_date']) ? sanitize_text_field($data['letter_date']) : '';
        $dto->letterDateGregorian = isset($data['letter_date_gregorian']) ? sanitize_text_field($data['letter_date_gregorian']) : '';
        $dto->recipient = isset($data['recipient']) ? sanitize_text_field($data['recipient']) : '';
        $dto->signer = isset($data['signer']) ? intval($data['signer']) : 0;
        $dto->subject = isset($data['subject']) ? sanitize_text_field($data['subject']) : '';
        $dto->content = isset($data['content']) ? wp_kses_post($data['content']) : '';
        $priority = isset($data['priority']) ? sanitize_key($data['priority']) : 'normal';
        $dto->priority = in_array($priority, ['low', 'normal', 'medium', 'high', 'urgent'], true) ? $priority : 'normal';
        $confidentiality = isset( $data['confidentiality'] ) ? sanitize_key( $data['confidentiality'] ) : 'normal';
        $dto->confidentiality = in_array( $confidentiality, [ 'normal', 'confidential', 'highly_confidential' ], true ) ? $confidentiality : 'normal';
        $dto->notes = isset($data['notes']) ? sanitize_textarea_field($data['notes']) : '';
        $dto->referenceNumber = isset( $data['reference_number'] ) ? sanitize_text_field( JalaliDate::toEnglishNumbers( (string) $data['reference_number'] ) ) : '';
        $dto->ccRecipients = isset( $data['cc_recipients'] ) && is_array( $data['cc_recipients'] ) ? array_values( array_filter( array_map( 'intval', $data['cc_recipients'] ) ) ) : [];
        $method = isset( $data['delivery_method'] ) ? sanitize_key( $data['delivery_method'] ) : '';
        $dto->deliveryMethod = isset( self::DELIVERY_METHODS[ $method ] ) ? $method : '';
        $dto->sentAt = isset( $data['sent_at'] ) ? sanitize_text_field( $data['sent_at'] ) : '';
        $sentGregorian = isset( $data['sent_at_gregorian'] ) ? sanitize_text_field( $data['sent_at_gregorian'] ) : '';
        $dto->sentAtGregorian = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sentGregorian ) ? $sentGregorian : '';
        
        if (isset($data['status'])) {
            $dto->status = sanitize_text_field($data['status']);
        }
        
        return $dto;
    }
    
    /**
     * Validate DTO
     */
    public function validate() {
        $errors = [];
        
        if (empty($this->number)) {
            $errors['letter_number'] = 'شماره نامه الزامی است.';
        }
        
        if (empty($this->letterDate)) {
            $errors['letter_date'] = 'تاریخ نامه الزامی است.';
        }
        
        if (empty($this->subject)) {
            $errors['subject'] = 'موضوع نامه الزامی است.';
        }

        if ($this->status !== 'draft') {
            if (empty($this->recipient)) {
                $errors['recipient'] = 'گیرنده نامه الزامی است.';
            }

            if (empty($this->signer)) {
                $errors['signer'] = 'امضاکننده نامه الزامی است.';
            }

            if (empty(trim(wp_strip_all_tags($this->content)))) {
                $errors['content'] = 'متن نامه الزامی است.';
            }
        }
        
        return $errors;
    }
}

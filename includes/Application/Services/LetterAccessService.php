<?php
/**
 * Authorization rules for correspondence (view, edit, delete, refer, approve).
 *
 * @package PersianOfficeAutomation\Application\Services
 */

namespace PersianOfficeAutomation\Application\Services;

use PersianOfficeAutomation\Domain\Entity\Correspondence;
use PersianOfficeAutomation\Infrastructure\Repository\CorrespondenceRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LetterAccessService {

	/** @var CorrespondenceRepository|null */
	private static $repository = null;

	private static function repository(): CorrespondenceRepository {
		if ( self::$repository === null ) {
			self::$repository = new CorrespondenceRepository();
		}
		return self::$repository;
	}

	public static function isSupervisor( int $userId ): bool {
		return user_can( $userId, 'manage_options' ) || user_can( $userId, 'persian_oa_manage_all_letters' );
	}

	/**
	 * Creator, primary recipient, CC recipient or referral party.
	 */
	public static function isStakeholder( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || $userId <= 0 ) {
			return false;
		}
		if ( (int) $letter->getCreatedBy() === $userId || (int) $letter->getPrimaryRecipient() === $userId ) {
			return true;
		}
		return self::repository()->isParticipant( (int) $letter->getId(), $userId );
	}

	public static function isConfidential( $letter ): bool {
		return $letter instanceof Correspondence
			&& in_array( (string) $letter->getConfidentiality(), [ 'confidential', 'highly_confidential' ], true );
	}

	public static function hasOfficeAccess( int $userId ): bool {
		return $userId > 0 && ( user_can( $userId, 'persian_oa_access' ) || user_can( $userId, 'manage_options' ) );
	}

	public static function canView( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || ! self::hasOfficeAccess( $userId ) ) {
			return false;
		}

		if ( $letter->getStatus() === 'draft' ) {
			if ( $letter->getType() === 'internal' ) {
				return (int) $letter->getCreatedBy() === $userId || user_can( $userId, 'manage_options' );
			}
			return (int) $letter->getCreatedBy() === $userId || self::isSupervisor( $userId );
		}

		if ( self::isSupervisor( $userId ) || self::isStakeholder( $letter, $userId ) ) {
			return true;
		}

		if ( $letter->getType() === 'internal' || self::isConfidential( $letter ) ) {
			return false;
		}

		if ( ! SecretariatService::userCanAccess( (int) $letter->getSecretariatId(), $userId ) ) {
			return false;
		}

		return user_can( $userId, 'persian_oa_view_letter' );
	}

	public static function canEdit( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || ! self::hasOfficeAccess( $userId ) ) {
			return false;
		}
		if ( $letter->getStatus() === 'cancelled' ) {
			return false;
		}
		if ( $letter->getType() === 'internal' ) {
			return $letter->getStatus() === 'draft' && (int) $letter->getCreatedBy() === $userId;
		}
		if ( self::isSupervisor( $userId ) ) {
			return true;
		}
		if ( ! SecretariatService::userCanAccess( (int) $letter->getSecretariatId(), $userId ) ) {
			return false;
		}
		if ( ! user_can( $userId, 'persian_oa_edit_letter' ) ) {
			return false;
		}
		if ( $letter->getStatus() === 'draft' ) {
			return (int) $letter->getCreatedBy() === $userId;
		}
		// Officially approved, archived, or replied letters are locked for non-supervisors.
		if ( in_array( (string) $letter->getStatus(), [ 'approved', 'archived' ], true ) || ! empty( $letter->getRepliedAt() ) ) {
			return false;
		}
		return self::isStakeholder( $letter, $userId );
	}

	public static function canDelete( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || ! self::hasOfficeAccess( $userId ) ) {
			return false;
		}
		if ( $letter->getStatus() === 'cancelled' ) {
			return false;
		}
		if ( $letter->getType() === 'internal' && $letter->getStatus() === 'draft' && (int) $letter->getCreatedBy() === $userId ) {
			return true;
		}
		if ( self::isSupervisor( $userId ) ) {
			return true;
		}
		if ( ! user_can( $userId, 'persian_oa_delete_letter' ) ) {
			return false;
		}
		if ( ! SecretariatService::userCanAccess( (int) $letter->getSecretariatId(), $userId ) ) {
			return false;
		}
		return self::canView( $letter, $userId );
	}

	public static function canRefer( $letter, int $userId ): bool {
		if ( ! self::canView( $letter, $userId ) || in_array( (string) $letter->getStatus(), [ 'draft', 'cancelled' ], true ) ) {
			return false;
		}
		if ( self::isSupervisor( $userId ) || user_can( $userId, 'persian_oa_create_referral' ) ) {
			return true;
		}
		return self::isStakeholder( $letter, $userId );
	}

	/**
	 * Signer of an outgoing letter or a correspondence supervisor.
	 */
	public static function canApproveOutgoing( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || $letter->getType() !== 'outgoing' || ! self::hasOfficeAccess( $userId ) ) {
			return false;
		}
		return self::isSupervisor( $userId ) || (int) $letter->getPrimaryRecipient() === $userId;
	}

	/**
	 * Primary recipient (or a supervisor) may record the response of an incoming letter.
	 */
	public static function canRecordReply( $letter, int $userId ): bool {
		if ( ! $letter instanceof Correspondence || $letter->getType() !== 'incoming' || $letter->getRepliedAt() || ! self::hasOfficeAccess( $userId ) ) {
			return false;
		}
		if ( in_array( (string) $letter->getStatus(), [ 'cancelled', 'draft', 'archived' ], true ) ) {
			return false;
		}
		return (int) $letter->getPrimaryRecipient() === $userId || self::canEdit( $letter, $userId );
	}
}

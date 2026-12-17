<?php
/**
 * Featured Event Data Transfer Object.
 *
 * @package DAME\DTO
 */

declare(strict_types=1);

namespace DAME\DTO;

/**
 * Readonly DTO representing a featured homepage event banner.
 */
readonly class FeaturedEventDTO {

	/**
	 * Constructor.
	 *
	 * @param int         $id                Agenda post ID.
	 * @param string      $title             Event title.
	 * @param string      $profile           Event lifecycle profile slug.
	 * @param string      $start_date        Event start date (YYYY-MM-DD).
	 * @param string      $end_date          Event end date (YYYY-MM-DD).
	 * @param string      $banner_url        Full banner image URL.
	 * @param string      $banner_alt        Accessible image alt text.
	 * @param int         $banner_width      Banner image intrinsic width.
	 * @param int         $banner_height     Banner image intrinsic height.
	 * @param string      $target_url        Canonical target URL.
	 * @param string      $target_type       Canonical target type ('wp_page' or 'agenda_event').
	 * @param int         $target_post_id    Canonical target WordPress post ID.
	 * @param string|null $helloasso_url     Public HelloAsso campaign URL if available.
	 * @param bool        $registration_open Whether online registration is currently open.
	 */
	public function __construct(
		public int $id,
		public string $title,
		public string $profile,
		public string $start_date,
		public string $end_date,
		public string $banner_url,
		public string $banner_alt,
		public int $banner_width,
		public int $banner_height,
		public string $target_url,
		public string $target_type,
		public int $target_post_id,
		public ?string $helloasso_url = null,
		public bool $registration_open = false,
	) {}

	/**
	 * Converts DTO to an associative array matching the REST & TypeScript contract.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'                => $this->id,
			'title'             => $this->title,
			'profile'           => $this->profile,
			'start_date'        => $this->start_date,
			'end_date'          => $this->end_date,
			'banner_url'        => $this->banner_url,
			'banner_alt'        => $this->banner_alt,
			'banner_width'      => $this->banner_width,
			'banner_height'     => $this->banner_height,
			'target_url'        => $this->target_url,
			'target_type'       => $this->target_type,
			'target_post_id'    => $this->target_post_id,
			'helloasso_url'     => $this->helloasso_url,
			'registration_open' => $this->registration_open,
		);
	}
}

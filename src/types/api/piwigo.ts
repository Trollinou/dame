/**
 * Contrats TypeScript pour les galeries Piwigo publiques exposées par eg-media.
 * Fichier strictement isolé sans dépendance WordPress ni DOM.
 */

export interface PiwigoGalleryImage {
	id: number;
	thumb_url: string;
	full_url: string;
	width: number;
	height: number;
	alt: string;
}

export interface PiwigoPublicGalleryResponse {
	album_id: number;
	title: string;
	count: number;
	cover_url: string;
	images: PiwigoGalleryImage[];
}

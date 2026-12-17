/**
 * Contrats TypeScript pour les bannières d'événements en accueil et le menu PWA dynamique.
 * Fichier strictement isolé sans dépendance WordPress ni DOM.
 */

export type FeaturedEventTargetType = 'wp_page' | 'agenda_event';

export interface DameFeaturedEventItem {
	id: number;
	title: string;
	profile: string;
	start_date: string; // YYYY-MM-DD
	end_date: string; // YYYY-MM-DD
	banner_url: string;
	banner_alt: string;
	banner_width: number;
	banner_height: number;
	target_url: string;
	target_type: FeaturedEventTargetType;
	target_post_id: number;
	helloasso_url: string | null;
	registration_open: boolean;
}

export interface DameFeaturedEventsResponse {
	items: DameFeaturedEventItem[];
	generated_at: string; // ISO 8601
}

export interface DamePwaMenuItem {
	id: number;
	object_id: number;
	parent: number | string;
	title: string;
	menu_order: number;
	modified?: string;
	object_type?: 'page' | 'dame_agenda';
	url?: string;
	is_dynamic?: boolean;
}

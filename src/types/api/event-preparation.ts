/**
 * Contrats TypeScript pour la checklist de préparation des événements et son tableau de bord.
 * Fichier strictement isolé sans dépendance WordPress ni DOM.
 */

export type EventChecklistStepStatus =
	| 'done'
	| 'overdue'
	| 'upcoming'
	| 'not_applicable';

export interface EventPreparationTask {
	key: string;
	label: string;
	status: EventChecklistStepStatus;
	due_date: string | null; // YYYY-MM-DD (jalon calculé)
	is_post_event: boolean;
}

export interface EventPreparationSummary {
	id: number;
	title: string;
	profile: string;
	profile_label: string;
	start_date: string; // YYYY-MM-DD
	end_date: string; // YYYY-MM-DD
	days_delta: number;
	is_finished: boolean;
	completed_count: number;
	total_applicable_count: number;
	overdue_count: number;
	tasks: EventPreparationTask[];
	canonical_url: string;
}

export interface EventPreparationDashboardResponse {
	items: EventPreparationSummary[];
	total_overdue_tasks: number;
	generated_at: string; // ISO 8601
}

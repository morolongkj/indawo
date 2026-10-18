export interface IndawoDocument { id: string; owner_type: string; owner_id: string; customer_id: string | null; category: string; title: string; original_name: string; mime_type: string; size_bytes: number; visibility: 'internal' | 'customer'; notes: string | null; created_at: string; }
export interface DocumentOwner { id: string; label: string; detail: string; }
export const DOCUMENT_CATEGORIES = ['contract', 'proof_of_payment', 'id_document', 'guest_list', 'event_plan', 'permit', 'invoice', 'other'];
export const DOCUMENT_OWNERS = ['customer', 'booking', 'stay', 'event', 'quotation', 'invoice', 'payment'] as const;

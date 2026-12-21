/** Order statuses in workflow order, shared by the account page and the admin panel. */
export const ORDER_STATUSES = ['new', 'under_review', 'in_progress', 'completed'];

const STATUS_CLASSES = {
    new: 'bg-blue-50 text-blue-700',
    under_review: 'bg-amber-50 text-amber-700',
    in_progress: 'bg-violet-50 text-violet-700',
    completed: 'bg-emerald-50 text-emerald-700',
};

export function orderStatusClass(status) {
    return STATUS_CLASSES[status] || STATUS_CLASSES.new;
}

export function orderStatusLabelKey(status) {
    return `order.status.${status}`;
}

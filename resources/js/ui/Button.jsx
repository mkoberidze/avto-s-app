
const VARIANTS = {
    primary: 'bg-accent text-white hover:bg-accent-dark',
    secondary: 'bg-navy text-white hover:bg-navy-light',
    ghost: 'border border-line bg-white text-navy hover:bg-surface',
    danger: 'text-red-700 hover:bg-red-50',
};

export const buttonClass = (variant = 'primary', className = '') => (
    `inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-5 py-2.5 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-50 ${VARIANTS[variant] || VARIANTS.primary} ${className}`
);

/**
 * A button, or any element styled as one via `as` (e.g. `<Button as={Link} to="/cart">`).
 * Never wrap a Button in a Link: nested interactive elements are invalid HTML.
 */
export default function Button({ as: Component = 'button', variant = 'primary', className = '', type, children, ...props }) {
    const extra = Component === 'button' ? { type: type || 'button' } : {};
    return (
        <Component className={buttonClass(variant, className)} {...extra} {...props}>
            {children}
        </Component>
    );
}

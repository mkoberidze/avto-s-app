
export default function AdminPageHeader({ kicker, title, text, actions = null }) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4">
            <div>
                {kicker ? <p className="section-kicker">{kicker}</p> : null}
                <h1 className="section-title">{title}</h1>
                {text ? <p className="mt-2 text-sm text-muted">{text}</p> : null}
            </div>
            {actions}
        </div>
    );
}

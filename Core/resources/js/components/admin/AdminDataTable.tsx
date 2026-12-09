import type { ReactNode } from 'react';

interface AdminDataTableProps {
    children: ReactNode;
    className?: string;
}

export function AdminDataTable({ children, className }: AdminDataTableProps) {
    return (
        <div className={`overflow-x-auto rounded-xl border border-border bg-card shadow-sm ${className ?? ''}`}>
            <table className="w-full min-w-[640px] text-sm">{children}</table>
        </div>
    );
}

export function AdminTableHead({ children }: { children: ReactNode }) {
    return (
        <thead>
            <tr className="border-b border-border bg-muted text-start text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                {children}
            </tr>
        </thead>
    );
}

export function AdminTableBody({ children }: { children: ReactNode }) {
    return <tbody className="divide-y divide-border">{children}</tbody>;
}

export function AdminTableRow({ children, onClick }: { children: ReactNode; onClick?: () => void }) {
    return (
        <tr
            className={onClick ? 'cursor-pointer transition-colors hover:bg-muted' : undefined}
            onClick={onClick}
        >
            {children}
        </tr>
    );
}

export function AdminTableCell({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return <td className={`px-4 py-3 text-foreground ${className ?? ''}`}>{children}</td>;
}

export function AdminTableHeaderCell({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return <th className={`px-4 py-3 text-start ${className ?? ''}`}>{children}</th>;
}

export function AdminEmptyState({
    message,
    action,
}: {
    message: string;
    action?: ReactNode;
}) {
    return (
        <div className="rounded-xl border border-dashed border-border bg-card px-6 py-12 text-center text-sm text-muted-foreground">
            <p>{message}</p>
            {action ? <div className="mt-4 flex justify-center">{action}</div> : null}
        </div>
    );
}

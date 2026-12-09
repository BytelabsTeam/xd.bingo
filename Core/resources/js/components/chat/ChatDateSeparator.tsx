interface ChatDateSeparatorProps {
    label: string;
}

export function ChatDateSeparator({ label }: ChatDateSeparatorProps) {
    return (
        <div className="flex justify-center py-2">
            <span className="rounded-full bg-muted/80 px-3 py-1 text-xs font-medium text-muted-foreground shadow-sm backdrop-blur-sm">
                {label}
            </span>
        </div>
    );
}

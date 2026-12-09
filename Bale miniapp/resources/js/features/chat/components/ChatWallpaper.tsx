/**
 * Chat wallpaper — theme-derived gradient blobs + SVG doodle mask
 * (`public/images/chatBackground/pattern.svg`).
 */
export function ChatWallpaper() {
    return (
        <div className="chat-wallpaper" aria-hidden="true">
            <div className="chat-wallpaper__base" />
            <div className="chat-wallpaper__pattern" />
        </div>
    );
}

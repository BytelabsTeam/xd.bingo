import { Navigate } from 'react-router-dom';

/** Legacy route — Own Tags now lives under `/admin/tags?tab=own`. */
export function AdminOwnTagsPage() {
    return <Navigate to="/admin/tags?tab=own" replace />;
}

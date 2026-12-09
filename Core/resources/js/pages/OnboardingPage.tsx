import { Navigate } from 'react-router-dom';

/** Legacy route — onboarding now continues on `/login` in the same chat thread. */
export function OnboardingPage() {
    return <Navigate to="/login" replace />;
}

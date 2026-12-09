import { LegalMarkdown } from '../components/LegalMarkdown';
import { PRIVACY_POLICY_MD } from '../content/privacyPolicy.md';

export function PrivacyPolicyScreen() {
    return (
        <section id="screen-privacy" className="screen screen-legal active">
            <div className="legal-screen">
                <LegalMarkdown source={PRIVACY_POLICY_MD} />
            </div>
        </section>
    );
}

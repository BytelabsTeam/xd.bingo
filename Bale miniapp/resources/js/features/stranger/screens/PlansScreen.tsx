import { SubscriptionPlansPicker } from '../components/SubscriptionPlansPicker';
import { goBack } from '@/features/stranger/controllers/navigationController';

export function PlansScreen() {
    return (
        <section id="screen-plans" className="screen screen-plans screen-plans--brutal active">
            <SubscriptionPlansPicker onBack={() => goBack()} />
        </section>
    );
}

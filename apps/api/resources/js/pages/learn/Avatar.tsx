import { router } from '@inertiajs/react';
import { AvatarBuilder } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';

/** The learner builds their own avatar (same builder as the parent's Avatar tab and the app). */
export default function Avatar({ learner }: LearnPageProps) {
    return (
        <LearnLayout title="My avatar" active="avatar">
            <AvatarBuilder learnerUuid={learner.uuid} name={learner.first_name} onSaved={() => router.visit('/learn/home')} />
        </LearnLayout>
    );
}

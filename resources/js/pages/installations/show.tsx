import { lazy, Suspense } from 'react';
import type { ComponentProps } from 'react';
import { Skeleton } from '@/components/ui/skeleton';
const LegacyInstallation = lazy(() => import('./legacy-show'));

export default function InstallationShow(
    props: ComponentProps<typeof LegacyInstallation>,
) {
    return (
        <Suspense fallback={<Skeleton className="h-40 w-full" />}>
            <LegacyInstallation {...props} />
        </Suspense>
    );
}

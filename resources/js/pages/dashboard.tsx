import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, ChevronRight, KeyRound, Palette, ShieldAlert, User } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, SharedData } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

const quickLinks = [
    {
        title: 'Profile',
        description: 'Update your name and email address',
        href: () => route('profile.edit'),
        icon: User,
    },
    {
        title: 'Password',
        description: 'Change your account password',
        href: () => route('password.edit'),
        icon: KeyRound,
    },
    {
        title: 'Appearance',
        description: 'Switch between light and dark mode',
        href: () => route('appearance'),
        icon: Palette,
    },
];

export default function Dashboard() {
    const { auth } = usePage<SharedData>().props;
    const getInitials = useInitials();
    const user = auth.user;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-4 p-4 sm:gap-6 sm:p-6">
                <div>
                    <h1 className="font-semibold text-xl sm:text-2xl">Welcome back, {user.name}</h1>
                    <p className="text-muted-foreground text-sm">Here's a quick overview of your account.</p>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {quickLinks.map((link) => (
                        <Link
                            key={link.title}
                            href={link.href()}
                            prefetch
                            className="rounded-lg outline-hidden focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <Card className="h-full transition-colors hover:bg-accent/50 active:bg-accent">
                                <CardContent className="flex items-center gap-4 p-4 sm:p-6">
                                    <div className="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted">
                                        <link.icon className="size-5 text-muted-foreground" />
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium text-sm">{link.title}</p>
                                        <p className="truncate text-muted-foreground text-xs">{link.description}</p>
                                    </div>
                                    <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                </CardContent>
                            </Card>
                        </Link>
                    ))}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Account</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <Avatar className="size-12 overflow-hidden rounded-full">
                                <AvatarImage src={user.avatar} alt={user.name} />
                                <AvatarFallback className="rounded-full bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                                    {getInitials(user.name)}
                                </AvatarFallback>
                            </Avatar>
                            <div className="min-w-0">
                                <p className="truncate font-medium text-sm">{user.name}</p>
                                <p className="truncate text-muted-foreground text-sm">{user.email}</p>
                            </div>
                        </div>

                        {user.email_verified_at ? (
                            <Badge variant="secondary" className="w-fit gap-1">
                                <CheckCircle2 className="size-3" />
                                Email verified
                            </Badge>
                        ) : (
                            <Badge variant="outline" className="w-fit gap-1 text-amber-600 dark:text-amber-500">
                                <ShieldAlert className="size-3" />
                                Email not verified
                            </Badge>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

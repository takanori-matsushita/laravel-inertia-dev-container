import { Link, usePage } from '@inertiajs/react';
import { KeyRound, LogOut, Palette, User } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import type { SharedData } from '@/types';

const accountLinks = [
    {
        title: 'Profile',
        href: () => route('profile.edit'),
        icon: User,
    },
    {
        title: 'Password',
        href: () => route('password.edit'),
        icon: KeyRound,
    },
    {
        title: 'Appearance',
        href: () => route('appearance'),
        icon: Palette,
    },
];

const menuItemClassName =
    'flex items-center gap-2 rounded-sm px-2 py-1.5 text-sm outline-hidden transition-colors hover:bg-accent hover:text-accent-foreground';

// Account menu in the top header, built with native <details>/<summary> instead of
// a JS dropdown primitive. <details> has no built-in "close on outside click" or
// "close on Escape" behavior, so we add that ourselves below.
export function AccountMenu() {
    const { auth } = usePage<SharedData>().props;
    const getInitials = useInitials();
    const user = auth.user;
    const detailsRef = useRef<HTMLDetailsElement>(null);

    useEffect(() => {
        const details = detailsRef.current;
        if (!details) return;

        const close = () => {
            details.open = false;
        };

        const handlePointerDown = (event: MouseEvent) => {
            if (details.open && !details.contains(event.target as Node)) {
                close();
            }
        };

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && details.open) {
                close();
                details.querySelector('summary')?.focus();
            }
        };

        document.addEventListener('mousedown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('mousedown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, []);

    const closeMenu = () => {
        if (detailsRef.current) {
            detailsRef.current.open = false;
        }
    };

    return (
        <details ref={detailsRef} className="group relative">
            <summary
                className="flex size-9 cursor-pointer list-none items-center justify-center rounded-full outline-hidden focus-visible:ring-2 focus-visible:ring-ring [&::-webkit-details-marker]:hidden"
                aria-label="Account menu"
            >
                <Avatar className="size-9 overflow-hidden rounded-full">
                    <AvatarImage src={user.avatar} alt={user.name} />
                    <AvatarFallback className="rounded-full bg-neutral-200 text-black text-xs dark:bg-neutral-700 dark:text-white">
                        {getInitials(user.name)}
                    </AvatarFallback>
                </Avatar>
            </summary>

            <div className="absolute top-full right-0 z-50 mt-2 w-56 rounded-md border bg-popover p-1 text-popover-foreground shadow-md">
                <div className="px-2 py-1.5 text-sm">
                    <p className="truncate font-medium">{user.name}</p>
                    <p className="truncate text-muted-foreground text-xs">{user.email}</p>
                </div>

                <div className="-mx-1 my-1 h-px bg-muted" />

                {accountLinks.map((link) => (
                    <Link key={link.title} href={link.href()} prefetch onClick={closeMenu} className={menuItemClassName}>
                        <link.icon className="size-4 shrink-0" />
                        {link.title}
                    </Link>
                ))}

                <div className="-mx-1 my-1 h-px bg-muted" />

                <Link method="post" href={route('logout')} as="button" onClick={closeMenu} className={`w-full text-left ${menuItemClassName}`}>
                    <LogOut className="size-4 shrink-0" />
                    Log out
                </Link>
            </div>
        </details>
    );
}

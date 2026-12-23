export type CrewMember = { user_id: number; roles: string[] };
export type CrewRole = { value: string; label: string };
type Person = { id: number; name: string };
type Decision = { status: string; issues: string[] };
type Team = {
    assigned_user_id: number | null;
    assigned_user?: { name: string } | null;
    crew?: (CrewMember & { user?: Person | null })[];
};

/** Everyone who goes to an order, the person in charge first; null when nobody has been put in charge. */
export function teamIds(order: Team): (number | null)[] {
    return [
        order.assigned_user_id,
        ...(order.crew ?? [])
            .map((member) => member.user_id)
            .filter((id) => id !== order.assigned_user_id),
    ];
}

export function teamNames(order: Team): string[] {
    return [
        order.assigned_user?.name,
        ...(order.crew ?? [])
            .filter((member) => member.user_id !== order.assigned_user_id)
            .map((member) => member.user?.name),
    ].filter((name): name is string => !!name);
}

/** What is sent: the person in charge only counts here when they have a function. */
export function savedCrew(
    crew: CrewMember[],
    responsibleId: number | null,
): CrewMember[] {
    return crew.filter(
        (member) => member.user_id !== responsibleId || member.roles.length > 0,
    );
}

export function toggleRole(
    crew: CrewMember[],
    userId: number,
    role: string,
): CrewMember[] {
    const member = crew.find((item) => item.user_id === userId);

    if (!member) {
        return [...crew, { user_id: userId, roles: [role] }];
    }

    return crew.map((item) =>
        item === member
            ? {
                  ...item,
                  roles: item.roles.includes(role)
                      ? item.roles.filter((value) => value !== role)
                      : [...item.roles, role],
              }
            : item,
    );
}

/** What stops or must be confirmed about those who go with the person in charge. */
export function companionProblems(
    crew: CrewMember[],
    responsibleId: number | null,
    decisions: (Person & Decision)[] | null | undefined,
) {
    const found = crew
        .filter((member) => member.user_id !== responsibleId)
        .map((member) => decisions?.find((item) => item.id === member.user_id))
        .filter((item) => !!item && item.status !== 'available') as (Person &
        Decision)[];

    return {
        blocked: found.filter((item) => item.status === 'unavailable'),
        warnings: found.filter((item) => item.status !== 'unavailable'),
    };
}

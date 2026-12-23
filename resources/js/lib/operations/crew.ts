/** Who goes and what they do; the key says who, such as "user:4", "person:7" or "external:2". */
export type CrewMember = {
    key: string;
    roles: string[];
    name?: string | null;
    company?: string | null;
};
export type CrewRole = { value: string; label: string };
export type CrewPerson = {
    key: string;
    name: string;
    kind: 'user' | 'person' | 'external';
};
export type CrewDecision = {
    key: string;
    name: string;
    status: string;
    issues: string[];
};
type Team = {
    assigned_user_id: number | null;
    assigned_user?: { name: string } | null;
    crew?: CrewMember[];
};

export const userKey = (id: number | string | null | undefined) =>
    id ? `user:${id}` : null;

const companions = (order: Team) =>
    (order.crew ?? []).filter(
        (member) => member.key !== userKey(order.assigned_user_id),
    );

/** The users who go to an order, the person in charge first; null when nobody has been put in charge. */
export function teamIds(order: Team): (number | null)[] {
    return [
        order.assigned_user_id,
        ...companions(order)
            .filter((member) => member.key.startsWith('user:'))
            .map((member) => Number(member.key.slice(5))),
    ];
}

/** Everyone who goes, with or without an account. */
export function teamNames(order: Team): string[] {
    return [
        order.assigned_user?.name,
        ...companions(order).map((member) => member.name),
    ].filter((name): name is string => !!name);
}

/** What is sent: the person in charge only counts here when they have a function. */
export function savedCrew(
    crew: CrewMember[],
    responsible: string | null,
): CrewMember[] {
    return crew.filter(
        (member) => member.key !== responsible || member.roles.length > 0,
    );
}

/** Someone from outside who is not in the list yet; null while the name is missing. */
export function newOutsider(name: string, company: string): CrewMember | null {
    const [who, from] = [name, company].map((text) =>
        text.trim().replace(/\s+/g, ' '),
    );

    return who
        ? {
              key: `new:${who}·${from}`.toLowerCase(),
              name: who,
              company: from || null,
              roles: [],
          }
        : null;
}

export function memberName(
    member: CrewMember,
    people: { key: string; name: string }[],
): string {
    return (
        people.find((person) => person.key === member.key)?.name ??
        ([member.name, member.company].filter(Boolean).join(' · ') ||
            member.key)
    );
}

export function toggleRole(
    crew: CrewMember[],
    key: string,
    role: string,
): CrewMember[] {
    const member = crew.find((item) => item.key === key);

    if (!member) {
        return [...crew, { key, roles: [role] }];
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
    responsible: string | null,
    decisions: CrewDecision[] | null | undefined,
) {
    const found = crew
        .filter((member) => member.key !== responsible)
        .map((member) => decisions?.find((item) => item.key === member.key))
        .filter((item): item is CrewDecision => !!item);

    return {
        blocked: found.filter((item) => item.status === 'unavailable'),
        warnings: found.filter((item) =>
            ['warning', 'unknown'].includes(item.status),
        ),
    };
}

import { Link } from '@inertiajs/react';
import type { FeatureCollection, Point } from 'geojson';
import type { LucideIcon } from 'lucide-react';
import {
    BatteryCharging,
    List,
    Map as MapIcon,
    MapPin,
    Plus,
    PlugZap,
    Search,
    Snowflake,
    Sun,
    X,
} from 'lucide-react';
import type { GeoJSONSource, MapLayerMouseEvent } from 'maplibre-gl';
import { useEffect, useMemo, useState } from 'react';
import type {
    serviceLabels,
    statusLabels,
} from '@/components/installations/installation-form';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Map,
    MapControls,
    MapMarker,
    MapPopup,
    MarkerContent,
    useMap,
} from '@/components/ui/map';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { DashboardInstallation } from '@/pages/dashboard';

type MonitoringFilter =
    | 'all'
    | 'attention'
    | 'healthy'
    | 'fault'
    | 'disconnected'
    | 'unmonitored';
type LifecycleFilter = 'all' | keyof typeof statusLabels;
type ViewMode = 'map' | 'list';

export default function InstallationMap({
    installations,
    canManageInstallations,
}: {
    installations: DashboardInstallation[];
    canManageInstallations: boolean;
}) {
    const [query, setQuery] = useState('');
    const [service, setService] = useState('all');
    const [provider, setProvider] = useState('all');
    const [monitoring, setMonitoring] = useState<MonitoringFilter>('all');
    const [lifecycle, setLifecycle] = useState<LifecycleFilter>('all');
    const [view, setView] = useState<ViewMode>('map');
    const [selectedId, setSelectedId] = useState<number | null>(null);

    const filteredInstallations = useMemo(() => {
        const normalizedQuery = query.trim().toLocaleLowerCase('es');

        return installations.filter((installation) => {
            const searchable = [
                installation.project_reference,
                installation.site_name,
                installation.customer_company,
                installation.customer_name,
                installation.site_locality,
                installation.site_city,
                installation.site_province_state,
            ]
                .filter(Boolean)
                .join(' ')
                .toLocaleLowerCase('es');

            return (
                (!normalizedQuery || searchable.includes(normalizedQuery)) &&
                (service === 'all' || installation.service_type === service) &&
                (provider === 'all' ||
                    installation.monitoring?.provider === provider) &&
                (lifecycle === 'all' || installation.status === lifecycle) &&
                matchesMonitoring(installation, monitoring)
            );
        });
    }, [installations, lifecycle, monitoring, provider, query, service]);

    const mappedInstallations = filteredInstallations.filter(hasCoordinates);
    const selected =
        mappedInstallations.find(
            (installation) => installation.id === selectedId,
        ) ?? null;
    const unmappedCount = installations.filter(
        (installation) => !hasCoordinates(installation),
    ).length;
    const hasActiveFilters =
        query.trim() !== '' ||
        service !== 'all' ||
        provider !== 'all' ||
        monitoring !== 'all' ||
        lifecycle !== 'all';

    const clearFilters = () => {
        setQuery('');
        setService('all');
        setProvider('all');
        setMonitoring('all');
        setLifecycle('all');
        setSelectedId(null);
    };

    return (
        <Card className="gap-0 overflow-hidden py-0 shadow-none">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b px-4 py-4 md:px-5">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <MapPin className="size-4 text-muted-foreground" />
                        <h2 className="font-semibold">Instalaciones</h2>
                        <Badge variant="outline">
                            {view === 'map'
                                ? mappedInstallations.length
                                : filteredInstallations.length}{' '}
                            visibles
                        </Badge>
                        {view === 'map' && mappedInstallations.length >= 40 && (
                            <Badge variant="secondary">
                                Agrupación automática
                            </Badge>
                        )}
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Busca, filtra y cambia de vista para revisar la
                        operación.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <div
                        className="flex rounded-md border p-0.5"
                        role="group"
                        aria-label="Vista de instalaciones"
                    >
                        <Button
                            type="button"
                            size="sm"
                            variant={view === 'map' ? 'secondary' : 'ghost'}
                            className="h-7 px-2.5"
                            onClick={() => setView('map')}
                            aria-pressed={view === 'map'}
                        >
                            <MapIcon className="size-3.5" />
                            Mapa
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={view === 'list' ? 'secondary' : 'ghost'}
                            className="h-7 px-2.5"
                            onClick={() => setView('list')}
                            aria-pressed={view === 'list'}
                        >
                            <List className="size-3.5" />
                            Lista
                        </Button>
                    </div>
                    {unmappedCount > 0 && (
                        <Button size="sm" variant="outline" asChild>
                            <Link href="/installations">
                                {unmappedCount} sin ubicar
                            </Link>
                        </Button>
                    )}
                    {canManageInstallations && (
                        <Button size="sm" asChild>
                            <Link href="/installations/create">
                                <Plus /> Nueva instalación
                            </Link>
                        </Button>
                    )}
                    <Button size="sm" variant="outline" asChild>
                        <Link href="/installations">Ver todas</Link>
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 border-b bg-muted/20 p-4 md:px-5 lg:grid-cols-[minmax(15rem,1fr)_repeat(4,minmax(9rem,0.32fr))_auto]">
                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Cliente, referencia o localidad"
                        aria-label="Buscar instalaciones"
                        className="pl-9"
                    />
                </div>
                <Select value={service} onValueChange={setService}>
                    <SelectTrigger aria-label="Filtrar por servicio">
                        <SelectValue placeholder="Servicio" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los servicios</SelectItem>
                        <SelectItem value="solar">Solar</SelectItem>
                        <SelectItem value="ev_charger">
                            Punto de recarga
                        </SelectItem>
                        <SelectItem value="hvac">Climatización</SelectItem>
                        <SelectItem value="electrical">Electricidad</SelectItem>
                    </SelectContent>
                </Select>
                <Select value={provider} onValueChange={setProvider}>
                    <SelectTrigger aria-label="Filtrar por proveedor">
                        <SelectValue placeholder="Proveedor" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">
                            Todos los proveedores
                        </SelectItem>
                        <SelectItem value="huawei">
                            Huawei FusionSolar
                        </SelectItem>
                        <SelectItem value="deye">Deye Cloud</SelectItem>
                    </SelectContent>
                </Select>
                <Select
                    value={monitoring}
                    onValueChange={(value) =>
                        setMonitoring(value as MonitoringFilter)
                    }
                >
                    <SelectTrigger aria-label="Filtrar por monitorización">
                        <SelectValue placeholder="Monitorización" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todos los estados</SelectItem>
                        <SelectItem value="attention">
                            Requiere atención
                        </SelectItem>
                        <SelectItem value="healthy">Operativa</SelectItem>
                        <SelectItem value="fault">Con avería</SelectItem>
                        <SelectItem value="disconnected">
                            Desconectada
                        </SelectItem>
                        <SelectItem value="unmonitored">
                            Sin monitorización
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select
                    value={lifecycle}
                    onValueChange={(value) =>
                        setLifecycle(value as LifecycleFilter)
                    }
                >
                    <SelectTrigger aria-label="Filtrar por fase">
                        <SelectValue placeholder="Fase" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Todas las fases</SelectItem>
                        {(
                            [
                                'lead',
                                'survey_booked',
                                'quoted',
                                'approved',
                                'scheduled',
                                'in_progress',
                                'completed',
                                'cancelled',
                            ] as Array<keyof typeof statusLabels>
                        ).map((status) => (
                            <SelectItem key={status} value={status}>
                                {installationStatusName(status)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="self-center"
                    onClick={clearFilters}
                    disabled={!hasActiveFilters}
                >
                    <X className="size-3.5" />
                    Limpiar
                </Button>
            </div>

            {view === 'map' ? (
                <div className="relative h-[32rem] lg:h-[38rem]">
                    <Map center={[-3.7038, 40.4168]} zoom={5.4}>
                        <MapViewport installations={mappedInstallations} />
                        <MapControls />
                        {mappedInstallations.length >= 40 ? (
                            <ClusteredInstallationLayer
                                installations={mappedInstallations}
                                onSelect={setSelectedId}
                            />
                        ) : (
                            mappedInstallations.map((installation) => (
                                <MapMarker
                                    key={installation.id}
                                    longitude={Number(
                                        installation.site_longitude,
                                    )}
                                    latitude={Number(
                                        installation.site_latitude,
                                    )}
                                    onClick={() =>
                                        setSelectedId(installation.id)
                                    }
                                >
                                    <MarkerContent
                                        ariaLabel={`Abrir ${installationLabel(installation)}`}
                                        className={markerClassName(
                                            installation.service_type,
                                            installation.monitoring?.status ??
                                                null,
                                            installation.monitoring?.is_stale ??
                                                false,
                                        )}
                                    >
                                        <ServiceIcon
                                            service={installation.service_type}
                                            className="size-4"
                                        />
                                    </MarkerContent>
                                </MapMarker>
                            ))
                        )}
                        {selected && (
                            <MapPopup
                                longitude={Number(selected.site_longitude)}
                                latitude={Number(selected.site_latitude)}
                                onClose={() => setSelectedId(null)}
                            >
                                <InstallationPreview installation={selected} />
                            </MapPopup>
                        )}
                    </Map>

                    <div className="pointer-events-none absolute bottom-3 left-3 z-10 flex max-w-[calc(100%-1.5rem)] flex-wrap gap-x-3 gap-y-1 rounded-md border bg-background/95 px-3 py-2 text-[11px] text-muted-foreground shadow-sm backdrop-blur">
                        <LegendDot
                            className="bg-emerald-500"
                            label="Operativa"
                        />
                        <LegendDot className="bg-red-500" label="Avería" />
                        <LegendDot
                            className="bg-zinc-500"
                            label="Desconectada"
                        />
                        <LegendDot
                            className="bg-amber-500"
                            label="Sin datos recientes"
                        />
                    </div>

                    {mappedInstallations.length === 0 && (
                        <div className="pointer-events-none absolute inset-0 z-10 grid place-items-center bg-background/55 p-6 backdrop-blur-[1px]">
                            <div className="rounded-lg border bg-background px-5 py-4 text-center shadow-sm">
                                <p className="text-sm font-medium">
                                    No hay instalaciones ubicadas para estos
                                    filtros
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Prueba otra búsqueda, cambia los filtros o
                                    usa la vista de lista.
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            ) : (
                <InstallationList installations={filteredInstallations} />
            )}
        </Card>
    );
}

function InstallationList({
    installations,
}: {
    installations: DashboardInstallation[];
}) {
    const displayed = installations.slice(0, 100);

    if (installations.length === 0) {
        return (
            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                <List className="mb-3 size-7 text-muted-foreground" />
                <p className="text-sm font-medium">
                    No hay instalaciones para estos filtros
                </p>
                <p className="mt-1 text-xs text-muted-foreground">
                    Prueba otra búsqueda o cambia los filtros.
                </p>
            </div>
        );
    }

    return (
        <div>
            <div className="max-h-[38rem] overflow-auto">
                <table className="w-full min-w-[58rem] text-sm">
                    <thead className="sticky top-0 z-10 bg-background">
                        <tr className="border-b text-left text-xs text-muted-foreground">
                            <th className="px-5 py-3 font-medium">
                                Instalación
                            </th>
                            <th className="px-4 py-3 font-medium">Cliente</th>
                            <th className="px-4 py-3 font-medium">Ubicación</th>
                            <th className="px-4 py-3 font-medium">Fase</th>
                            <th className="px-4 py-3 font-medium">
                                Monitorización
                            </th>
                            <th className="w-20 px-5 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {displayed.map((installation) => (
                            <tr
                                key={installation.id}
                                className="hover:bg-muted/35"
                            >
                                <td className="px-5 py-3.5">
                                    <div className="flex items-center gap-2">
                                        <ServiceIcon
                                            service={installation.service_type}
                                            className="size-4 shrink-0 text-muted-foreground"
                                        />
                                        <div className="min-w-0">
                                            <div className="truncate font-medium">
                                                {installationLabel(
                                                    installation,
                                                )}
                                            </div>
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                {serviceName(
                                                    installation.service_type,
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td className="max-w-52 truncate px-4 py-3.5">
                                    {installation.customer_company ||
                                        installation.customer_name ||
                                        'Sin cliente'}
                                </td>
                                <td className="max-w-56 px-4 py-3.5">
                                    {hasCoordinates(installation) ? (
                                        <span className="block truncate">
                                            {installationLocation(installation)}
                                        </span>
                                    ) : (
                                        <Badge
                                            variant="outline"
                                            className="border-amber-500/30 text-amber-700 dark:text-amber-400"
                                        >
                                            Sin ubicar
                                        </Badge>
                                    )}
                                </td>
                                <td className="px-4 py-3.5">
                                    <Badge variant="outline">
                                        {installationStatusName(
                                            installation.status,
                                        )}
                                    </Badge>
                                </td>
                                <td className="px-4 py-3.5">
                                    <Badge
                                        variant="outline"
                                        className={monitoringBadgeClass(
                                            installation,
                                        )}
                                    >
                                        {monitoringListLabel(installation)}
                                    </Badge>
                                </td>
                                <td className="px-5 py-3.5 text-right">
                                    <Button size="sm" variant="ghost" asChild>
                                        <Link
                                            href={`/installations/${installation.id}`}
                                        >
                                            Abrir
                                        </Link>
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {installations.length > displayed.length && (
                <p className="border-t bg-muted/20 px-5 py-3 text-xs text-muted-foreground">
                    Se muestran las primeras {displayed.length} instalaciones.
                    Usa los filtros para acotar los resultados.
                </p>
            )}
        </div>
    );
}

function ClusteredInstallationLayer({
    installations,
    onSelect,
}: {
    installations: DashboardInstallation[];
    onSelect: (id: number) => void;
}) {
    const { map, isLoaded } = useMap();
    const data = useMemo<FeatureCollection<Point>>(
        () => ({
            type: 'FeatureCollection',
            features: installations.map((installation) => ({
                type: 'Feature',
                geometry: {
                    type: 'Point',
                    coordinates: [
                        Number(installation.site_longitude),
                        Number(installation.site_latitude),
                    ],
                },
                properties: {
                    id: installation.id,
                    mapState: installationMapState(installation),
                },
            })),
        }),
        [installations],
    );

    useEffect(() => {
        if (!map || !isLoaded) {
            return;
        }

        const sourceId = 'dashboard-installations';
        const clusterLayerId = 'dashboard-installation-clusters';
        const clusterCountLayerId = 'dashboard-installation-cluster-count';
        const pointLayerId = 'dashboard-installation-points';

        const addLayers = () => {
            const existingSource = map.getSource(sourceId) as
                | GeoJSONSource
                | undefined;

            if (existingSource) {
                existingSource.setData(data);

                return;
            }

            map.addSource(sourceId, {
                type: 'geojson',
                data,
                cluster: true,
                clusterMaxZoom: 13,
                clusterRadius: 48,
            });
            map.addLayer({
                id: clusterLayerId,
                type: 'circle',
                source: sourceId,
                filter: ['has', 'point_count'],
                paint: {
                    'circle-color': [
                        'step',
                        ['get', 'point_count'],
                        '#2563eb',
                        25,
                        '#1d4ed8',
                        100,
                        '#1e3a8a',
                    ],
                    'circle-radius': [
                        'step',
                        ['get', 'point_count'],
                        19,
                        25,
                        23,
                        100,
                        28,
                    ],
                    'circle-stroke-color': '#ffffff',
                    'circle-stroke-width': 2,
                },
            });
            map.addLayer({
                id: clusterCountLayerId,
                type: 'symbol',
                source: sourceId,
                filter: ['has', 'point_count'],
                layout: {
                    'text-field': ['get', 'point_count_abbreviated'],
                    'text-size': 12,
                },
                paint: {
                    'text-color': '#ffffff',
                },
            });
            map.addLayer({
                id: pointLayerId,
                type: 'circle',
                source: sourceId,
                filter: ['!', ['has', 'point_count']],
                paint: {
                    'circle-color': [
                        'match',
                        ['get', 'mapState'],
                        'fault',
                        '#dc2626',
                        'disconnected',
                        '#71717a',
                        'stale',
                        '#f59e0b',
                        'healthy',
                        '#059669',
                        'solar',
                        '#f59e0b',
                        'ev_charger',
                        '#059669',
                        'hvac',
                        '#0284c7',
                        'electrical',
                        '#7c3aed',
                        '#2563eb',
                    ],
                    'circle-radius': 8,
                    'circle-stroke-color': '#ffffff',
                    'circle-stroke-width': 2,
                },
            });
        };

        const handleClusterClick = async (event: MapLayerMouseEvent) => {
            const feature = event.features?.[0];
            const coordinates =
                feature?.geometry.type === 'Point'
                    ? feature.geometry.coordinates
                    : null;
            const clusterId = Number(feature?.properties?.cluster_id);
            const source = map.getSource(sourceId) as GeoJSONSource | undefined;

            if (!coordinates || !source || Number.isNaN(clusterId)) {
                return;
            }

            const zoom = await source.getClusterExpansionZoom(clusterId);
            map.easeTo({
                center: [Number(coordinates[0]), Number(coordinates[1])],
                zoom,
            });
        };
        const handlePointClick = (event: MapLayerMouseEvent) => {
            const id = Number(event.features?.[0]?.properties?.id);

            if (!Number.isNaN(id)) {
                onSelect(id);
            }
        };
        const showPointer = () => {
            map.getCanvas().style.cursor = 'pointer';
        };
        const resetPointer = () => {
            map.getCanvas().style.cursor = '';
        };

        addLayers();
        map.on('style.load', addLayers);
        map.on('click', clusterLayerId, handleClusterClick);
        map.on('click', pointLayerId, handlePointClick);
        map.on('mouseenter', clusterLayerId, showPointer);
        map.on('mouseleave', clusterLayerId, resetPointer);
        map.on('mouseenter', pointLayerId, showPointer);
        map.on('mouseleave', pointLayerId, resetPointer);

        return () => {
            map.off('style.load', addLayers);
            map.off('click', clusterLayerId, handleClusterClick);
            map.off('click', pointLayerId, handlePointClick);
            map.off('mouseenter', clusterLayerId, showPointer);
            map.off('mouseleave', clusterLayerId, resetPointer);
            map.off('mouseenter', pointLayerId, showPointer);
            map.off('mouseleave', pointLayerId, resetPointer);
            resetPointer();

            if (map.getLayer(clusterCountLayerId)) {
                map.removeLayer(clusterCountLayerId);
            }

            if (map.getLayer(clusterLayerId)) {
                map.removeLayer(clusterLayerId);
            }

            if (map.getLayer(pointLayerId)) {
                map.removeLayer(pointLayerId);
            }

            if (map.getSource(sourceId)) {
                map.removeSource(sourceId);
            }
        };
    }, [data, isLoaded, map, onSelect]);

    return null;
}

function MapViewport({
    installations,
}: {
    installations: DashboardInstallation[];
}) {
    const { map, isLoaded } = useMap();

    useEffect(() => {
        if (!map || !isLoaded) {
            return;
        }

        if (installations.length === 0) {
            map.flyTo({ center: [-3.7038, 40.4168], zoom: 5.2 });

            return;
        }

        if (installations.length === 1) {
            map.flyTo({
                center: [
                    Number(installations[0].site_longitude),
                    Number(installations[0].site_latitude),
                ],
                zoom: 11,
            });

            return;
        }

        const longitudes = installations.map((item) =>
            Number(item.site_longitude),
        );
        const latitudes = installations.map((item) =>
            Number(item.site_latitude),
        );

        map.fitBounds(
            [
                [Math.min(...longitudes), Math.min(...latitudes)],
                [Math.max(...longitudes), Math.max(...latitudes)],
            ],
            { padding: 70, maxZoom: 11, duration: 500 },
        );
    }, [installations, isLoaded, map]);

    return null;
}

function matchesMonitoring(
    installation: DashboardInstallation,
    filter: MonitoringFilter,
) {
    if (filter === 'all') {
        return true;
    }

    if (filter === 'unmonitored') {
        return installation.monitoring === null;
    }

    if (!installation.monitoring) {
        return false;
    }

    if (filter === 'attention') {
        return (
            installation.monitoring.status === 'fault' ||
            installation.monitoring.status === 'disconnected' ||
            installation.monitoring.is_stale
        );
    }

    if (filter === 'healthy') {
        return (
            installation.monitoring.status === 'healthy' &&
            !installation.monitoring.is_stale
        );
    }

    return installation.monitoring.status === filter;
}

function hasCoordinates(installation: DashboardInstallation) {
    return (
        installation.site_latitude !== null &&
        installation.site_longitude !== null &&
        !Number.isNaN(Number(installation.site_latitude)) &&
        !Number.isNaN(Number(installation.site_longitude))
    );
}

function installationMapState(installation: DashboardInstallation) {
    if (installation.monitoring?.status === 'fault') {
        return 'fault';
    }

    if (installation.monitoring?.status === 'disconnected') {
        return 'disconnected';
    }

    if (installation.monitoring?.is_stale) {
        return 'stale';
    }

    if (installation.monitoring?.status === 'healthy') {
        return 'healthy';
    }

    return installation.service_type;
}

function InstallationPreview({
    installation,
}: {
    installation: DashboardInstallation;
}) {
    const monitoring = installation.monitoring;

    return (
        <div className="w-80 max-w-[calc(100vw-5rem)] bg-popover p-1 pr-5 text-popover-foreground">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <ServiceIcon
                            service={installation.service_type}
                            className="size-4 text-muted-foreground"
                        />
                        <div className="font-medium text-popover-foreground">
                            {installation.project_reference ||
                                serviceName(installation.service_type)}
                        </div>
                        <Badge variant="outline">
                            {installationStatusName(installation.status)}
                        </Badge>
                    </div>
                    <div className="mt-1 text-sm text-muted-foreground">
                        {installation.customer_company ||
                            installation.customer_name ||
                            'Sin cliente'}
                    </div>
                </div>
                <Button size="sm" asChild>
                    <Link href={`/installations/${installation.id}`}>
                        Abrir
                    </Link>
                </Button>
            </div>
            <div className="mt-3 grid gap-2 text-sm text-muted-foreground">
                <span>
                    {[
                        installation.site_name,
                        installation.site_locality,
                        installation.site_city,
                        installation.site_province_state,
                    ]
                        .filter(Boolean)
                        .join(', ') || 'Sin ubicación'}
                </span>
                <span>
                    {installation.scheduled_date
                        ? `Programada para ${formatDate(installation.scheduled_date)}`
                        : 'Sin fecha programada'}
                </span>
                {monitoring ? (
                    <div className="mt-1 border-t pt-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge variant="outline">
                                {monitoring.provider === 'huawei'
                                    ? 'Huawei FusionSolar'
                                    : 'Deye Cloud'}
                            </Badge>
                            <span
                                className={`size-2 rounded-full ${statusDotClass(monitoring.status, monitoring.is_stale)}`}
                            />
                            <span className="font-medium text-popover-foreground">
                                {statusText(
                                    monitoring.status,
                                    monitoring.is_stale,
                                )}
                            </span>
                        </div>
                        <div className="mt-2 truncate text-xs">
                            {monitoring.station_name || 'Estación sin nombre'}
                        </div>
                        <div className="mt-3 grid grid-cols-2 gap-2">
                            <Metric
                                label="Potencia ahora"
                                value={formatMetric(
                                    monitoring.current_power_kw,
                                    'kW',
                                )}
                            />
                            <Metric
                                label="Energía hoy"
                                value={formatMetric(
                                    monitoring.today_energy_kwh,
                                    'kWh',
                                )}
                            />
                        </div>
                        <p className="mt-3 text-xs">
                            {monitoring.is_stale &&
                            monitoring.status === 'healthy'
                                ? 'Los datos de monitorización están atrasados.'
                                : monitoring.message}
                        </p>
                        <p className="mt-1 text-[11px]">
                            Actualizado{' '}
                            {formatMonitoringDate(monitoring.synced_at)}
                        </p>
                    </div>
                ) : (
                    <span>
                        {installation.system_power_kw
                            ? `${installation.system_power_kw} kW instalados · Sin monitorización`
                            : installation.charger_power_kw
                              ? `Cargador de ${installation.charger_power_kw} kW`
                              : 'Sin monitorización conectada'}
                    </span>
                )}
            </div>
        </div>
    );
}

function ServiceIcon({
    service,
    className,
}: {
    service: keyof typeof serviceLabels;
    className?: string;
}) {
    const icons: Record<keyof typeof serviceLabels, LucideIcon> = {
        solar: Sun,
        ev_charger: BatteryCharging,
        hvac: Snowflake,
        electrical: PlugZap,
    };
    const Icon = icons[service];

    return <Icon className={className} />;
}

function markerClassName(
    service: keyof typeof serviceLabels,
    status: 'healthy' | 'fault' | 'disconnected' | null,
    isStale: boolean,
) {
    if (status === 'fault') {
        return 'bg-red-600 text-white dark:bg-red-500 dark:text-red-950';
    }

    if (status === 'disconnected') {
        return 'bg-zinc-600 text-white dark:bg-zinc-400 dark:text-zinc-950';
    }

    if (isStale) {
        return 'bg-amber-500 text-white dark:text-amber-950';
    }

    if (status === 'healthy') {
        return 'bg-emerald-600 text-white dark:bg-emerald-500 dark:text-emerald-950';
    }

    return {
        solar: 'bg-amber-500 text-white',
        ev_charger: 'bg-emerald-600 text-white',
        hvac: 'bg-sky-600 text-white',
        electrical: 'bg-violet-600 text-white',
    }[service];
}

function Metric({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-md border border-border bg-secondary p-2 text-secondary-foreground">
            <div className="text-[11px] text-muted-foreground">{label}</div>
            <div className="font-medium text-secondary-foreground">{value}</div>
        </div>
    );
}

function LegendDot({ className, label }: { className: string; label: string }) {
    return (
        <span className="flex items-center gap-1.5">
            <span className={`size-2 rounded-full ${className}`} />
            {label}
        </span>
    );
}

function installationLabel(installation: DashboardInstallation) {
    return (
        installation.project_reference ||
        installation.site_name ||
        installation.customer_company ||
        installation.customer_name ||
        serviceName(installation.service_type)
    );
}

function installationLocation(installation: DashboardInstallation) {
    return (
        [
            installation.site_name,
            installation.site_locality,
            installation.site_city,
            installation.site_province_state,
        ]
            .filter(Boolean)
            .join(', ') || 'Sin ubicación'
    );
}

function monitoringListLabel(installation: DashboardInstallation) {
    if (!installation.monitoring) {
        return 'Sin conectar';
    }

    return statusText(
        installation.monitoring.status,
        installation.monitoring.is_stale,
    );
}

function monitoringBadgeClass(installation: DashboardInstallation) {
    const monitoring = installation.monitoring;

    if (!monitoring) {
        return 'text-muted-foreground';
    }

    if (monitoring.status === 'fault') {
        return 'border-red-500/30 text-red-700 dark:text-red-400';
    }

    if (monitoring.status === 'disconnected') {
        return 'border-zinc-500/30 text-zinc-700 dark:text-zinc-300';
    }

    if (monitoring.is_stale) {
        return 'border-amber-500/30 text-amber-700 dark:text-amber-400';
    }

    return 'border-emerald-500/30 text-emerald-700 dark:text-emerald-400';
}

function serviceName(service: keyof typeof serviceLabels) {
    return {
        solar: 'Instalación solar',
        ev_charger: 'Punto de recarga',
        hvac: 'Climatización',
        electrical: 'Instalación eléctrica',
    }[service];
}

function installationStatusName(status: keyof typeof statusLabels) {
    return {
        lead: 'Contacto',
        survey_booked: 'Visita concertada',
        quoted: 'Presupuestada',
        approved: 'Aprobada',
        scheduled: 'Programada',
        in_progress: 'En curso',
        completed: 'Completada',
        cancelled: 'Cancelada',
    }[status];
}

function formatMetric(value: string | null, unit: string) {
    if (value === null) {
        return '—';
    }

    return `${Number(value).toLocaleString('es-ES', {
        minimumFractionDigits: 1,
        maximumFractionDigits: 2,
    })} ${unit}`;
}

function statusText(
    status: 'healthy' | 'fault' | 'disconnected' | null,
    isStale: boolean,
) {
    if (isStale && status === 'healthy') {
        return 'Datos atrasados';
    }

    return status === 'healthy'
        ? 'Operativa'
        : status === 'fault'
          ? 'Avería'
          : status === 'disconnected'
            ? 'Desconectada'
            : 'Pendiente de datos';
}

function statusDotClass(
    status: 'healthy' | 'fault' | 'disconnected' | null,
    isStale: boolean,
) {
    if (isStale && status === 'healthy') {
        return 'bg-amber-500';
    }

    return status === 'healthy'
        ? 'bg-emerald-500'
        : status === 'fault'
          ? 'bg-red-500'
          : status === 'disconnected'
            ? 'bg-zinc-500'
            : 'bg-amber-500';
}

function formatMonitoringDate(value: string | null) {
    return value
        ? new Intl.DateTimeFormat('es-ES', {
              dateStyle: 'short',
              timeStyle: 'short',
          }).format(new Date(value))
        : 'nunca';
}

function formatDate(value: string) {
    return new Intl.DateTimeFormat('es-ES', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${value}T00:00:00`));
}

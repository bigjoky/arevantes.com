import { useEffect, useState } from 'react';

type Place = { id: number; code: string | null; name: string };
export type ContractTown = {
    code: string;
    name: string;
    province_id: number;
    province: string | null;
};

/** Town where the person is hired, by its INE code. Empty: that of the work center. */
export function ContractTownFields({ town }: { town?: ContractTown | null }) {
    const [province, setProvince] = useState(String(town?.province_id ?? ''));
    const [code, setCode] = useState(town?.code ?? '');
    const [provinces, setProvinces] = useState<Place[]>([]);
    const [loaded, setLoaded] = useState<{ province: string; list: Place[] }>({
        province: '',
        list: [],
    });
    const [failed, setFailed] = useState(false);
    const towns = loaded.province === province ? loaded.list : [];

    useEffect(() => {
        const controller = new AbortController();
        load('/api/locations/provinces', controller.signal)
            .then(setProvinces)
            .catch(() => !controller.signal.aborted && setFailed(true));

        return () => controller.abort();
    }, []);
    useEffect(() => {
        if (!province) {
            return;
        }

        const controller = new AbortController();
        load(
            `/api/locations/municipalities?province_id=${province}`,
            controller.signal,
        )
            .then((list) =>
                setLoaded({ province, list: list.filter((item) => item.code) }),
            )
            .catch(() => !controller.signal.aborted && setFailed(true));

        return () => controller.abort();
    }, [province]);

    return (
        <>
            <label>
                Provincia de contratación
                <select
                    value={province}
                    onChange={(event) => {
                        setProvince(event.target.value);
                        setCode('');
                    }}
                >
                    <option value="">Según el centro de trabajo</option>
                    {town && !provinces.length && (
                        <option value={town.province_id}>
                            {town.province}
                        </option>
                    )}
                    {provinces.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.name}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Municipio de contratación
                {!province && (
                    <input
                        type="hidden"
                        name="contract_municipality_code"
                        value=""
                    />
                )}
                <select
                    name="contract_municipality_code"
                    value={code}
                    disabled={!province}
                    required={province !== ''}
                    onChange={(event) => setCode(event.target.value)}
                >
                    <option value="">
                        {province
                            ? 'Seleccionar'
                            : 'Según el centro de trabajo'}
                    </option>
                    {town && code === town.code && !towns.length && (
                        <option value={town.code}>{town.name}</option>
                    )}
                    {towns.map((item) => (
                        <option key={item.id} value={item.code ?? ''}>
                            {item.name}
                        </option>
                    ))}
                </select>
                <small>
                    Decide sus festivos autonómicos y locales, y con ellos sus
                    días de vacaciones.
                </small>
            </label>
            {failed && (
                <p role="alert" className="text-destructive">
                    No se han podido cargar los municipios. Recarga la página.
                </p>
            )}
        </>
    );
}

async function load(url: string, signal: AbortSignal): Promise<Place[]> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return response.json();
}

import { cells } from '@lumora/core';
import { Canvas, useFrame, useThree } from '@react-three/fiber';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { Mesh } from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { EARTH, GROUND, MATERIAL_COLOUR, WATER, WEAK, type ViewProps } from './shared';

/**
 * The 3D Workbench view (Sprint 9B, S9-1): React Three Fiber, code-drawn
 * parts only (no textures or models at launch). Loaded lazily, so three.js
 * is only downloaded on Workbench pages. Picking uses an invisible plane
 * through the build grid, so x and y match the 2D view and the tests.
 */
export default function View3D({ scene, design, cursor, weak, testing, onCell, onHover, label }: ViewProps) {
    const depth = scene.depth ?? 3;
    const road = scene.road ?? 0;
    return (
        <div className="relative w-full" style={{ aspectRatio: '16 / 10', background: 'linear-gradient(#D9EEFF, #F5FAFF)' }} role="img" aria-label={label}>
            <Canvas camera={{ position: [scene.width * 0.5, scene.height * 0.9, scene.width * 1.05], fov: 45 }} dpr={[1, 1.75]} frameloop="demand">
                <ambientLight intensity={0.75} />
                <directionalLight position={[6, 12, 8]} intensity={1.1} />
                <Controls target={[scene.width / 2, scene.height / 3, depth / 2]} />
                {scene.ground.map((g, x) => (
                    <group key={x}>
                        {g > 0 && <Box at={[x + 0.5, g / 2, depth / 2]} size={[1, g, depth]} colour={EARTH} />}
                        {g > 0 && <Box at={[x + 0.5, g - 0.03, depth / 2]} size={[1, 0.06, depth]} colour={GROUND} />}
                        {g === 0 && road > 0 && <Box at={[x + 0.5, (road - 1) / 2, depth / 2]} size={[1, road - 1, depth]} colour={WATER} opacity={0.55} />}
                    </group>
                ))}
                {design.map((p, i) => {
                    const cs = cells(p);
                    const xs = cs.map(([x]) => x);
                    const ys = cs.map(([, y]) => y);
                    const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs) + 1, Math.min(...ys), Math.max(...ys) + 1];
                    const wide = p.kind === 'beam' ? depth : p.kind === 'pier' ? 0.8 : p.kind === 'brace' ? 0.3 : 1;
                    const z = p.kind === 'beam' ? depth / 2 : (p.z ?? 1) + 0.5;
                    return <Box key={i} at={[(x0 + x1) / 2, (y0 + y1) / 2, z]} size={[x1 - x0 - 0.04, y1 - y0 - 0.04, wide]} colour={MATERIAL_COLOUR[p.material] ?? '#999'} brace={p.kind === 'brace'} />;
                })}
                {weak.map((s, i) => <Box key={`w${i}`} at={[(s.from + s.to + 1) / 2, road + 0.5, depth / 2]} size={[s.to - s.from + 1, 1.1, depth + 0.1]} colour={WEAK} opacity={0.3} />)}
                {cursor && <Box at={[cursor.x + 0.5, cursor.y + 0.5, depth / 2]} size={[1, 1, depth + 0.02]} colour="#17202D" opacity={0.18} />}
                {testing && road > 0 && <Truck road={road} width={scene.width} depth={depth} />}
                <mesh position={[scene.width / 2, scene.height / 2, depth / 2]} visible={false}
                    onPointerDown={(e) => { e.stopPropagation(); onCell(Math.floor(e.point.x), Math.floor(e.point.y)); }}
                    onPointerMove={(e) => onHover?.(Math.floor(e.point.x), Math.floor(e.point.y))}>
                    <planeGeometry args={[scene.width, scene.height]} />
                    <meshBasicMaterial />
                </mesh>
            </Canvas>
        </div>
    );
}

function Box({ at, size, colour, opacity = 1, brace = false }: { at: [number, number, number]; size: [number, number, number]; colour: string; opacity?: number; brace?: boolean }) {
    return (
        <mesh position={at} rotation={brace ? [0, 0, Math.PI / 4] : [0, 0, 0]} scale={brace ? [0.95, 0.25, 1] : [1, 1, 1]}>
            <boxGeometry args={size} />
            <meshStandardMaterial color={colour} transparent={opacity < 1} opacity={opacity} />
        </mesh>
    );
}

function Truck({ road, width, depth }: { road: number; width: number; depth: number }) {
    const ref = useRef<Mesh>(null);
    const start = useMemo(() => performance.now(), []);
    const { invalidate } = useThree();
    useFrame(() => {
        const t = Math.min(1, (performance.now() - start) / 1400);
        if (ref.current) ref.current.position.x = 0.6 + t * (width - 1.2);
        if (t < 1) invalidate();
    });
    useEffect(() => invalidate(), [invalidate]);
    return (
        <mesh ref={ref} position={[0.6, road + 0.45, depth / 2]}>
            <boxGeometry args={[1.1, 0.8, 1.2]} />
            <meshStandardMaterial color="#F4B740" />
        </mesh>
    );
}

/** Orbit (drag), zoom (wheel or pinch), always looking at the build. Redraws only when moved. */
function Controls({ target }: { target: [number, number, number] }) {
    const { camera, gl, invalidate } = useThree();
    const [controls] = useState(() => new OrbitControls(camera, gl.domElement));
    useEffect(() => {
        controls.target.set(target[0], target[1], target[2]);
        controls.enablePan = false;
        controls.minDistance = 6;
        controls.maxDistance = 30;
        controls.maxPolarAngle = Math.PI / 2.05;
        controls.update();
        const onChange = () => invalidate();
        controls.addEventListener('change', onChange);
        return () => { controls.removeEventListener('change', onChange); controls.dispose(); };
    }, [controls, invalidate, target[0], target[1], target[2]]); // eslint-disable-line react-hooks/exhaustive-deps
    return null;
}

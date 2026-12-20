import { cells } from '@lumora/core';
import { Canvas, useThree } from '@react-three/fiber/native';
import { useEffect, useMemo, useRef, useState } from 'react';
import { PanResponder, View } from 'react-native';
import { EARTH, GROUND, MATERIAL_COLOUR, WATER, WEAK, type ViewProps } from './shared';

/**
 * The app's 3D Workbench view (Sprint 9C, S9-1): React Three Fiber on
 * `expo-gl`, the same code-drawn scene as the website. Drag sideways to turn
 * around the build, pinch-free; tap a spot to place. Any GL failure falls back
 * to the simple view (see the challenge screen's boundary).
 */
export default function View3D({ scene, design, cursor, weak, testing, onCell, label }: ViewProps) {
  const depth = scene.depth ?? 3;
  const road = scene.road ?? 0;
  const [angle, setAngle] = useState(0.35);
  const start = useRef(0.35);
  const pan = useMemo(() => PanResponder.create({
    onMoveShouldSetPanResponder: (_, g) => Math.abs(g.dx) > 12,
    onPanResponderGrant: () => { start.current = angle; },
    onPanResponderMove: (_, g) => setAngle(Math.max(-1.1, Math.min(1.1, start.current + g.dx / 250))),
  }), [angle]);
  const target: [number, number, number] = [scene.width / 2, scene.height / 3, depth / 2];
  const dist = scene.width * 1.15;
  return (
    <View accessibilityLabel={label} {...pan.panHandlers} style={{ width: '100%', aspectRatio: 16 / 11, backgroundColor: '#E6F3FF' }}>
      <Canvas frameloop="demand" camera={{ fov: 45, position: [target[0] + Math.sin(angle) * dist, scene.height * 0.9, target[2] + Math.cos(angle) * dist] }}>
        <Camera at={[target[0] + Math.sin(angle) * dist, scene.height * 0.9, target[2] + Math.cos(angle) * dist]} target={target} />
        <ambientLight intensity={0.75} />
        <directionalLight position={[6, 12, 8]} intensity={1.1} />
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
          return <Box key={i} at={[(x0 + x1) / 2, (y0 + y1) / 2, p.kind === 'beam' ? depth / 2 : (p.z ?? 1) + 0.5]} size={[x1 - x0 - 0.04, y1 - y0 - 0.04, wide]} colour={MATERIAL_COLOUR[p.material] ?? '#999'} />;
        })}
        {weak.map((s, i) => <Box key={`w${i}`} at={[(s.from + s.to + 1) / 2, road + 0.5, depth / 2]} size={[s.to - s.from + 1, 1.1, depth + 0.1]} colour={WEAK} opacity={0.3} />)}
        {cursor && <Box at={[cursor.x + 0.5, cursor.y + 0.5, depth / 2]} size={[1, 1, depth + 0.02]} colour="#17202D" opacity={0.18} />}
        {testing && road > 0 && <Box at={[scene.width / 2, road + 0.45, depth / 2]} size={[1.1, 0.8, 1.2]} colour="#F4B740" />}
        <mesh position={[scene.width / 2, scene.height / 2, depth / 2]} visible={false}
          onPointerDown={(e) => { e.stopPropagation(); onCell(Math.floor(e.point.x), Math.floor(e.point.y)); }}>
          <planeGeometry args={[scene.width, scene.height]} />
          <meshBasicMaterial />
        </mesh>
      </Canvas>
    </View>
  );
}

function Camera({ at, target }: { at: [number, number, number]; target: [number, number, number] }) {
  const { camera, invalidate } = useThree();
  useEffect(() => {
    camera.position.set(at[0], at[1], at[2]);
    camera.lookAt(target[0], target[1], target[2]);
    invalidate();
  }, [camera, invalidate, at[0], at[1], at[2], target[0], target[1], target[2]]); // eslint-disable-line react-hooks/exhaustive-deps
  return null;
}

function Box({ at, size, colour, opacity = 1 }: { at: [number, number, number]; size: [number, number, number]; colour: string; opacity?: number }) {
  return (
    <mesh position={at}>
      <boxGeometry args={size} />
      <meshStandardMaterial color={colour} transparent={opacity < 1} opacity={opacity} />
    </mesh>
  );
}

import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { useTelegramBackButton } from './useTelegramBackButton';

type Unregister = () => void;
type RegisterBackLayer = (onBack: () => void) => Unregister;

const BackLayerContext = createContext<RegisterBackLayer | null>(null);

interface BackLayerProviderProps {
    children: ReactNode;
    fallbackVisible: boolean;
    onFallbackBack: () => void;
}

export function BackLayerProvider({ children, fallbackVisible, onFallbackBack }: BackLayerProviderProps) {
    const layersRef = useRef<Array<() => void>>([]);
    const [layerCount, setLayerCount] = useState(0);
    const onFallbackBackRef = useRef(onFallbackBack);
    onFallbackBackRef.current = onFallbackBack;

    const registerBackLayer = useCallback((onBack: () => void): Unregister => {
        layersRef.current.push(onBack);
        setLayerCount(layersRef.current.length);
        return () => {
            layersRef.current = layersRef.current.filter((layer) => layer !== onBack);
            setLayerCount(layersRef.current.length);
        };
    }, []);

    const handleBack = useCallback(() => {
        const layers = layersRef.current;
        if (layers.length > 0) {
            layers[layers.length - 1]();
            return;
        }
        onFallbackBackRef.current();
    }, []);

    useTelegramBackButton(fallbackVisible || layerCount > 0, handleBack);

    return <BackLayerContext.Provider value={registerBackLayer}>{children}</BackLayerContext.Provider>;
}

export function useRegisterBackLayer(active: boolean, onBack: () => void): void {
    const register = useContext(BackLayerContext);
    const onBackRef = useRef(onBack);
    onBackRef.current = onBack;

    useEffect(() => {
        if (!active || !register) {
            return;
        }
        return register(() => onBackRef.current());
    }, [active, register]);
}

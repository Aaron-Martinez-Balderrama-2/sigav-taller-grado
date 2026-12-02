#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
SIGAV-UAGRM | Script CLI de Prueba Rápida
Ejecuta la inferencia local sobre una imagen de prueba e imprime el resumen en consola.
Uso: python test_cli.py [ruta_imagen]
"""

import sys
import os
import json
import cv2

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
if BASE_DIR not in sys.path:
    sys.path.append(BASE_DIR)

from ia_engine.detector import SIGAVDetector

def main():
    foto_path = sys.argv[1] if len(sys.argv) > 1 else os.path.join(BASE_DIR, 'prueba_foto', 'foto1.jpg')

    if not os.path.exists(foto_path):
        print(f"[ERROR] Archivo no encontrado: {foto_path}")
        return 1

    detector = SIGAVDetector(base_dir=BASE_DIR)
    frame = cv2.imread(foto_path)
    res = detector.procesar_frame(frame)

    print("\n" + "="*50)
    print(f"RESULTADOS SIGAV-IA: {os.path.basename(foto_path)}")
    print("="*50)
    print(f"Total Detecciones: {res.get('total_detecciones', 0)}")
    print(f"Total Vehículos:   {res.get('total_vehiculos', 0)}")
    print(f"Total Personas:    {res.get('total_personas', 0)}")
    if res.get('alertas'):
        print(f"Alertas:           {res['alertas']}")
    print("-" * 50)
    for i, d in enumerate(res.get('detecciones', []), 1):
        print(f"[{i}] {d['tipo_vehiculo']} | Color: {d['color_vehiculo']} | Placa: {d['placa']} (Conf: {d['confianza_placa']}%) | Chofer: {'SÍ' if d.get('tiene_chofer') else 'NO'} | Sospechoso: {'SÍ' if d.get('es_sospechoso') else 'NO'}")
    print("="*50 + "\n")
    return 0

if __name__ == '__main__':
    sys.exit(main())

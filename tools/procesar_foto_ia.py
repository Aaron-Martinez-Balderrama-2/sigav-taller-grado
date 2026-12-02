#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Motor de Inferencia de Demostración para SIGAV-UAGRM
Recibe una imagen (archivo en disco), ejecuta la cascada YOLOv8 ONNX:
1. Detección de vehículo (yolov8n.onnx)
2. Clasificación de color HSV (detector_color.py)
3. Localización de placa boliviana (placas_bolivia.onnx)
4. OCR de caracteres (caracteres_yolov8.onnx)
Retorna un JSON estructurado con los resultados y las imágenes en Base64.
"""

import cv2
import numpy as np
from ultralytics import YOLO
import os
import sys
import json
import base64
import argparse

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8", errors="replace")

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
if BASE_DIR not in sys.path:
    sys.path.append(BASE_DIR)

from detector_color import detectar_color_vehiculo

VEHICLE_MODEL_PATH = os.path.join(BASE_DIR, 'yolov8n.onnx')
PLATE_MODEL_PATH = os.path.join(BASE_DIR, 'placas_bolivia.onnx')
CHAR_MODEL_PATH = os.path.join(BASE_DIR, 'caracteres_yolov8.onnx')

NOMBRES_VEHICULOS = {
    1: "Bicicleta",
    2: "Auto",
    3: "Moto",
    5: "Bus",
    7: "Camion"
}

NOMBRES_CARACTERES = {
    0: '0', 1: '1', 2: '2', 3: '3', 4: '4', 5: '5', 6: '6', 7: '7', 8: '8', 9: '9',
    10: 'A', 11: 'B', 12: 'C', 13: 'D', 14: 'E', 15: 'F', 16: 'G', 17: 'H', 18: 'I', 19: 'J',
    20: 'K', 21: 'L', 22: 'M', 23: 'N', 24: 'O', 25: 'P', 26: 'Q', 27: 'R', 28: 'S', 29: 'T',
    30: 'U', 31: 'V', 32: 'W', 33: 'X', 34: 'Y', 35: 'Z'
}

def procesar_imagen(foto_path):
    if not os.path.exists(foto_path):
        return {"status": "error", "message": f"Archivo no encontrado: {foto_path}"}

    frame = cv2.imread(foto_path)
    if frame is None:
        return {"status": "error", "message": "No se pudo decodificar la imagen"}

    display_frame = frame.copy()

    # Cargar modelos
    vehicle_model = YOLO(VEHICLE_MODEL_PATH, task='detect')
    plate_model = YOLO(PLATE_MODEL_PATH, task='detect')
    char_model = YOLO(CHAR_MODEL_PATH, task='detect')

    # 1. Detectar vehículos (auto, moto, bus, camión, bici)
    vehicle_results = vehicle_model(frame, classes=[1, 2, 3, 5, 7], verbose=False)
    
    detecciones = []

    for result in vehicle_results:
        boxes = result.boxes
        for box in boxes:
            x1, y1, x2, y2 = map(int, box.xyxy[0])
            conf = float(box.conf[0])
            class_id = int(box.cls[0])
            nombre_vehiculo = NOMBRES_VEHICULOS.get(class_id, "Vehiculo")

            # Bounding box del vehículo (Azul)
            cv2.rectangle(display_frame, (x1, y1), (x2, y2), (255, 0, 0), 3)

            # Recorte del vehículo para color y placa
            vehicle_crop = frame[y1:y2, x1:x2]
            if vehicle_crop.size == 0:
                continue

            color_vehiculo = detectar_color_vehiculo(vehicle_crop)
            cv2.putText(display_frame, f"{nombre_vehiculo} ({color_vehiculo}) {conf:.2f}", 
                        (x1, max(25, y1 - 10)), cv2.FONT_HERSHEY_SIMPLEX, 0.7, (255, 0, 0), 2)

            # 2. Localizar placa
            plate_results = plate_model(vehicle_crop, verbose=False)
            for p_result in plate_results:
                p_boxes = p_result.boxes
                for p_box in p_boxes:
                    px1, py1, px2, py2 = map(int, p_box.xyxy[0])
                    p_conf = float(p_box.conf[0])

                    abs_px1 = x1 + px1
                    abs_py1 = y1 + py1
                    abs_px2 = x1 + px2
                    abs_py2 = y1 + py2

                    # Bounding box de placa (Verde)
                    cv2.rectangle(display_frame, (abs_px1, abs_py1), (abs_px2, abs_py2), (0, 255, 0), 2)

                    # 3. OCR de caracteres
                    pad_x, pad_y = 4, 4
                    px1_pad = max(0, px1 - pad_x)
                    py1_pad = max(0, py1 - pad_y)
                    px2_pad = min(vehicle_crop.shape[1], px2 + pad_x)
                    py2_pad = min(vehicle_crop.shape[0], py2 + pad_y)

                    plate_crop = vehicle_crop[py1_pad:py2_pad, px1_pad:px2_pad]
                    plate_text = ""
                    foto_placa_b64 = ""

                    if plate_crop.size > 0:
                        gray = cv2.cvtColor(plate_crop, cv2.COLOR_BGR2GRAY)
                        clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8,8))
                        eq = clahe.apply(gray)
                        plate_crop_eq = cv2.cvtColor(eq, cv2.COLOR_GRAY2BGR)

                        char_results = char_model(plate_crop_eq, conf=0.15, iou=0.9, verbose=False)
                        caracteres = []
                        for c_res in char_results:
                            for c_box in c_res.boxes:
                                cx1, cy1, cx2, cy2 = map(int, c_box.xyxy[0])
                                c_conf = float(c_box.conf[0])
                                c_cls = int(c_box.cls[0])
                                char_str = NOMBRES_CARACTERES.get(c_cls, "?")
                                if c_conf > 0.15:
                                    caracteres.append((cx1, char_str, cx1, cy1, cx2, cy2, c_conf))

                        # Ordenar de izquierda a derecha
                        caracteres.sort(key=lambda x: x[0])

                        # NMS Horizontal para suprimir solapamientos
                        caracteres_limpios = []
                        for c in caracteres:
                            if caracteres_limpios:
                                prev = caracteres_limpios[-1]
                                ancho_prev = prev[4] - prev[2]
                                if (c[0] - prev[0]) < (ancho_prev * 0.6):
                                    if c[6] > prev[6]:
                                        caracteres_limpios[-1] = c
                                    continue
                            caracteres_limpios.append(c)

                        plate_text = "".join([c[1] for c in caracteres_limpios])

                        # Dibujar recuadros amarillos sobre cada letra
                        for _, char, cx1, cy1, cx2, cy2, c_conf in caracteres_limpios:
                            c_abs_x1 = abs_px1 - pad_x + cx1
                            c_abs_y1 = abs_py1 - pad_y + cy1
                            c_abs_x2 = abs_px1 - pad_x + cx2
                            c_abs_y2 = abs_py1 - pad_y + cy2
                            cv2.rectangle(display_frame, (c_abs_x1, c_abs_y1), (c_abs_x2, c_abs_y2), (0, 255, 255), 1)

                        if plate_text:
                            cv2.putText(display_frame, plate_text, (abs_px1, max(25, abs_py1 - 10)), 
                                        cv2.FONT_HERSHEY_SIMPLEX, 0.9, (0, 255, 0), 2)

                        _, buf_placa = cv2.imencode('.jpg', plate_crop_eq)
                        foto_placa_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_placa).decode('utf-8')

                    detecciones.append({
                        "tipo_vehiculo": nombre_vehiculo,
                        "color_vehiculo": color_vehiculo,
                        "confianza_vehiculo": round(conf * 100, 1),
                        "placa": plate_text or "NO_LEGIBLE",
                        "confianza_placa": round(p_conf * 100, 1),
                        "foto_placa": foto_placa_b64
                    })

    # Convertir imagen procesada general a Base64
    _, buf_display = cv2.imencode('.jpg', display_frame)
    foto_anotada_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_display).decode('utf-8')

    return {
        "status": "success",
        "total_detecciones": len(detecciones),
        "detecciones": detecciones,
        "foto_anotada": foto_anotada_b64
    }

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("foto", type=str, help="Ruta de la imagen a procesar")
    args = parser.parse_args()

    res = procesar_imagen(args.foto)
    print(json.dumps(res, ensure_ascii=False))

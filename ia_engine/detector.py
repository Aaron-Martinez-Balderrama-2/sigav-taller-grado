#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
SIGAV-UAGRM | Motor Central Unificado de Inferencia IA
Detecta:
- Vehículos de 4 ruedas (Auto, Camioneta, Camión, Bus)
- Vehículos de 2 ruedas (Motocicletas)
- Movilidad activa (Bicicletas)
- Personas (Choferes en cabina, Motociclistas, Ciclistas, Peatones en carril)
- Localización y OCR de Placas Bolivianas
- Detección de anomalías: Vehículo 'SIN PLACA' y 'Peatón en Carril'
"""

import os
import sys
import base64
import cv2
import numpy as np
from ultralytics import YOLO

from .color import detectar_color_vehiculo

class SIGAVDetector:
    def __init__(self, base_dir=None):
        if base_dir is None:
            base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
        self.base_dir = base_dir

        self.model_vehicle_path = self._buscar_modelo(['yolov8n.onnx', 'models/yolov8n.onnx'])
        self.model_plate_path   = self._buscar_modelo(['placas_bolivia.onnx', 'models/placas_bolivia.onnx'])
        self.model_char_path    = self._buscar_modelo(['caracteres_yolov8.onnx', 'models/caracteres_yolov8.onnx'])

        print("[SIGAV IA] Inicializando modelos ONNX...")
        self.vehicle_model = YOLO(self.model_vehicle_path, task='detect')
        self.plate_model   = YOLO(self.model_plate_path, task='detect')
        self.char_model    = YOLO(self.model_char_path, task='detect')
        print("[SIGAV IA] Modelos cargados en memoria exitosamente.")

        self.nombres_clases = {
            0: "Persona",
            1: "Bicicleta",
            2: "Auto",
            3: "Moto",
            5: "Bus",
            7: "Camion"
        }

        self.nombres_caracteres = {
            0: '0', 1: '1', 2: '2', 3: '3', 4: '4', 5: '5', 6: '6', 7: '7', 8: '8', 9: '9',
            10: 'A', 11: 'B', 12: 'C', 13: 'D', 14: 'E', 15: 'F', 16: 'G', 17: 'H', 18: 'I', 19: 'J',
            20: 'K', 21: 'L', 22: 'M', 23: 'N', 24: 'O', 25: 'P', 26: 'Q', 27: 'R', 28: 'S', 29: 'T',
            30: 'U', 31: 'V', 32: 'W', 33: 'X', 34: 'Y', 35: 'Z'
        }

    def _buscar_modelo(self, nombres_posibles):
        for nombre in nombres_posibles:
            ruta = os.path.join(self.base_dir, nombre)
            if os.path.exists(ruta):
                return ruta
        return os.path.join(self.base_dir, nombres_posibles[0])

    @staticmethod
    def _calcular_solapamiento(box_a, box_b):
        """Calcula el porcentaje del área de box_a que queda contenida dentro de box_b."""
        ax1, ay1, ax2, ay2 = box_a
        bx1, by1, bx2, by2 = box_b

        ix1 = max(ax1, bx1)
        iy1 = max(ay1, by1)
        ix2 = min(ax2, bx2)
        iy2 = min(ay2, by2)

        if ix2 <= ix1 or iy2 <= iy1:
            return 0.0

        inter_area = (ix2 - ix1) * (iy2 - iy1)
        area_a = max(1, (ax2 - ax1) * (ay2 - ay1))
        return inter_area / area_a

    @classmethod
    def _es_conductor_de_vehiculo(cls, p_box, v_box, v_tipo):
        """
        Determina si una persona está realmente conduciendo/montada en el vehículo
        y evita confundir peatones que caminan al costado con el chofer.
        """
        px1, py1, px2, py2 = p_box
        vx1, vy1, vx2, vy2 = v_box
        vw = max(1, vx2 - vx1)
        cx_p = (px1 + px2) / 2.0
        solap = cls._calcular_solapamiento(p_box, v_box)

        if v_tipo in ("Moto", "Bicicleta"):
            return solap >= 0.30 and (vx1 - 0.10 * vw) <= cx_p <= (vx2 + 0.10 * vw)

        # Para Autos / Camiones / Buses: el centro horizontal debe estar en el interior (70% central)
        return solap >= 0.50 and (vx1 + 0.15 * vw) <= cx_p <= (vx2 - 0.15 * vw)

    @staticmethod
    def _dibujar_etiqueta(img, texto, x, y, bg_color, font_scale=0.55):
        """Dibuja etiqueta legible con fondo relleno y ajuste automático para no salirse del borde."""
        h_img, w_img = img.shape[:2]
        font = cv2.FONT_HERSHEY_SIMPLEX
        thickness = 2
        (tw, th), baseline = cv2.getTextSize(texto, font, font_scale, thickness)

        pad_x, pad_y = 6, 4
        x_clamped = max(4, min(int(x), max(4, w_img - tw - pad_x * 2 - 4)))
        y_clamped = max(th + pad_y * 2 + 4, min(int(y), h_img - 4))

        cv2.rectangle(
            img,
            (x_clamped, y_clamped - th - pad_y * 2),
            (x_clamped + tw + pad_x * 2, y_clamped),
            bg_color,
            -1
        )
        cv2.putText(
            img,
            texto,
            (x_clamped + pad_x, y_clamped - pad_y),
            font,
            font_scale,
            (255, 255, 255),
            thickness,
            cv2.LINE_AA
        )

    @classmethod
    def _placa_ya_reclamada(cls, box_placa, reclamadas):
        for r_box in reclamadas:
            if cls._calcular_solapamiento(box_placa, r_box) > 0.40 or cls._calcular_solapamiento(r_box, box_placa) > 0.40:
                return True
        return False

    def _leer_ocr_en_recorte(self, p_crop):
        """Aplica ecualización CLAHE y OCR de caracteres con NMS horizontal sobre un recorte de placa."""
        if p_crop is None or p_crop.size == 0:
            return "", None, []
        gray = cv2.cvtColor(p_crop, cv2.COLOR_BGR2GRAY)
        clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
        eq = clahe.apply(gray)
        p_crop_eq = cv2.cvtColor(eq, cv2.COLOR_GRAY2BGR)

        char_results = self.char_model(p_crop_eq, conf=0.15, iou=0.88, verbose=False)
        caracteres = []
        for c_res in char_results:
            for c_box in c_res.boxes:
                cx1, cy1, cx2, cy2 = map(int, c_box.xyxy[0])
                c_conf = float(c_box.conf[0])
                c_cls = int(c_box.cls[0])
                caracteres.append((cx1, self.nombres_caracteres.get(c_cls, "?"), cx1, cy1, cx2, cy2, c_conf))

        caracteres.sort(key=lambda item: item[0])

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

        texto = "".join([c[1] for c in caracteres_limpios])
        return texto, p_crop_eq, caracteres_limpios

    def procesar_frame(self, frame, incluir_imagenes=True):
        """
        Ejecuta la canalización completa de visión por computadora sobre un frame BGR.
        Si incluir_imagenes=False, omite la codificación Base64 para streaming HUD en tiempo real.
        """
        if frame is None or frame.size == 0:
            return {"status": "error", "message": "Frame inválido o vacío"}

        h_orig, w_orig = frame.shape[:2]
        display_frame = frame.copy() if incluir_imagenes else None

        # 1. Inferencia general (Vehículos + Personas: clases 0, 1, 2, 3, 5, 7)
        results = self.vehicle_model(frame, classes=[0, 1, 2, 3, 5, 7], conf=0.35, verbose=False)

        vehiculos_detectados = []
        personas_detectadas  = []

        # Filtrar ruido de fondo muy lejano (vehículos deben ocupar al menos 1.5% del cuadro del carril)
        min_vehiculo_area = (h_orig * w_orig) * 0.015
        min_persona_area  = (h_orig * w_orig) * 0.008

        for res in results:
            for b in res.boxes:
                x1, y1, x2, y2 = map(int, b.xyxy[0])
                cls_id = int(b.cls[0])
                conf   = float(b.conf[0])
                box    = (x1, y1, x2, y2)
                area   = (x2 - x1) * (y2 - y1)

                if cls_id == 0:
                    if area >= min_persona_area:
                        personas_detectadas.append({
                            "box": box,
                            "conf": conf,
                            "area": area,
                            "asociado": False
                        })
                else:
                    if area >= min_vehiculo_area:
                        vehiculos_detectados.append({
                            "box": box,
                            "conf": conf,
                            "area": area,
                            "cls_id": cls_id,
                            "nombre": self.nombres_clases.get(cls_id, "Vehiculo")
                        })

        # Ordenar vehículos por área (el vehículo principal en primer plano va primero)
        vehiculos_detectados.sort(key=lambda item: item["area"], reverse=True)

        detecciones_finales = []
        alertas_activas = []
        placas_reclamadas = []

        # 2. Procesamiento de Vehículos (con asociación de chofer y búsqueda de placa)
        for v in vehiculos_detectados:
            vx1, vy1, vx2, vy2 = v["box"]
            v_conf = v["conf"]
            v_tipo = v["nombre"]
            vh = vy2 - vy1
            vw = vx2 - vx1

            # Descartar fragmentos parciales cortados en los bordes inferior/superior (ej: solo parte del capó)
            if (vy2 >= h_orig - 4 and vh < h_orig * 0.24) or (vy1 <= 4 and vh < h_orig * 0.16):
                continue

            v_crop = frame[vy1:vy2, vx1:vx2]
            if v_crop.size == 0:
                continue

            color_v = detectar_color_vehiculo(v_crop)

            # Buscar chofer / conductor realmente dentro/sobre el vehículo
            tiene_chofer = False
            foto_chofer_b64 = None
            chofer_bbox = None
            for p in personas_detectadas:
                if self._es_conductor_de_vehiculo(p["box"], v["box"], v_tipo):
                    p["asociado"] = True
                    tiene_chofer = True
                    px1, py1, px2, py2 = p["box"]
                    chofer_bbox = [px1, py1, px2, py2]
                    if incluir_imagenes:
                        p_crop = frame[max(0, py1):min(h_orig, py2), max(0, px1):min(w_orig, px2)]
                        if p_crop.size > 0:
                            _, buf_p = cv2.imencode('.jpg', p_crop)
                            foto_chofer_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_p).decode('utf-8')
                        cv2.rectangle(display_frame, (px1, py1), (px2, py2), (180, 50, 220), 2)
                        etiqueta_chofer = "Ciclista" if v_tipo == "Bicicleta" else ("Motociclista" if v_tipo == "Moto" else "Chofer")
                        self._dibujar_etiqueta(display_frame, f"{etiqueta_chofer} {p['conf']*100:.0f}%", px1, py1 - 4, (180, 50, 220), 0.50)

            # Caso Especial: Bicicleta (no exige placa)
            if v_tipo == "Bicicleta":
                if incluir_imagenes:
                    cv2.rectangle(display_frame, (vx1, vy1), (vx2, vy2), (0, 180, 240), 2)
                    self._dibujar_etiqueta(display_frame, f"Bicicleta ({color_v})", vx1, vy1 - 4, (0, 160, 220), 0.55)

                detecciones_finales.append({
                    "tipo_vehiculo": "Bicicleta",
                    "color_vehiculo": color_v,
                    "confianza_vehiculo": round(v_conf * 100, 1),
                    "placa": "BICICLETA",
                    "confianza_placa": 100.0,
                    "es_sospechoso": False,
                    "alerta": None,
                    "tiene_chofer": tiene_chofer,
                    "bbox": [vx1, vy1, vx2, vy2],
                    "placa_bbox": None,
                    "chofer_bbox": chofer_bbox,
                    "foto_chofer": foto_chofer_b64,
                    "foto_placa": None
                })
                continue

            # Para Autos, Camiones, Buses y Motos -> Localización de Placa
            plate_results = self.plate_model(v_crop, verbose=False)
            placa_encontrada = False
            placa_solapada_otra = False
            texto_placa = ""
            conf_placa_pct = 0.0
            foto_placa_b64 = None
            placa_bbox = None

            for p_res in plate_results:
                for p_box in p_res.boxes:
                    px1, py1, px2, py2 = map(int, p_box.xyxy[0])
                    p_conf = float(p_box.conf[0])

                    abs_px1 = vx1 + px1
                    abs_py1 = vy1 + py1
                    abs_px2 = vx1 + px2
                    abs_py2 = vy1 + py2
                    abs_pbox = (abs_px1, abs_py1, abs_px2, abs_py2)

                    if self._placa_ya_reclamada(abs_pbox, placas_reclamadas):
                        placa_solapada_otra = True
                        continue

                    pad = 4
                    p_crop = v_crop[max(0, py1 - pad):min(v_crop.shape[0], py2 + pad),
                                    max(0, px1 - pad):min(v_crop.shape[1], px2 + pad)]

                    texto_placa, p_crop_eq, caracteres_limpios = self._leer_ocr_en_recorte(p_crop)
                    if len(texto_placa) >= 2:
                        placa_encontrada = True
                        placas_reclamadas.append(abs_pbox)
                        placa_bbox = [abs_px1, abs_py1, abs_px2, abs_py2]
                        conf_placa_pct = round(p_conf * 100, 1)

                        if incluir_imagenes:
                            cv2.rectangle(display_frame, (abs_px1, abs_py1), (abs_px2, abs_py2), (0, 210, 0), 2)
                            self._dibujar_etiqueta(display_frame, f"PLACA: {texto_placa}", abs_px1, abs_py1 - 6, (0, 165, 0), 0.60)
                            for _, _, ccx1, ccy1, ccx2, ccy2, _ in caracteres_limpios:
                                cv2.rectangle(display_frame,
                                              (abs_px1 - pad + ccx1, abs_py1 - pad + ccy1),
                                              (abs_px1 - pad + ccx2, abs_py1 - pad + ccy2),
                                              (0, 255, 255), 1)
                            _, buf_pl = cv2.imencode('.jpg', p_crop_eq)
                            foto_placa_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_pl).decode('utf-8')
                        break

            # Si este recorte solo solapaba el borde de otro auto con placa ya reclamada y está cortado en borde: omitir falso SIN_PLACA
            corte_lateral_borde = (vx1 <= 5 or vx2 >= w_orig - 5) and (vy2 >= h_orig - 5)
            if not placa_encontrada and placa_solapada_otra and corte_lateral_borde:
                continue

            es_sospechoso = False
            alerta_vehiculo = None

            if not placa_encontrada:
                texto_placa = "SIN_PLACA"
                es_sospechoso = True
                alerta_vehiculo = "VEHICULO_SIN_PLACA"
                alertas_activas.append(f"Vehículo {v_tipo} ingresó SIN PLACA visible (Posible sospechoso)")

                if incluir_imagenes:
                    cv2.rectangle(display_frame, (vx1, vy1), (vx2, vy2), (0, 100, 255), 3)
                    self._dibujar_etiqueta(display_frame, f"{v_tipo} ({color_v}) [SIN PLACA]", vx1, vy1 - 4, (0, 90, 220), 0.55)
            else:
                if incluir_imagenes:
                    cv2.rectangle(display_frame, (vx1, vy1), (vx2, vy2), (240, 100, 0), 3)
                    self._dibujar_etiqueta(display_frame, f"{v_tipo} ({color_v}) {v_conf*100:.0f}%", vx1, vy1 - 4, (200, 80, 0), 0.55)

            detecciones_finales.append({
                "tipo_vehiculo": v_tipo,
                "color_vehiculo": color_v,
                "confianza_vehiculo": round(v_conf * 100, 1),
                "placa": texto_placa,
                "confianza_placa": conf_placa_pct,
                "es_sospechoso": es_sospechoso,
                "alerta": alerta_vehiculo,
                "tiene_chofer": tiene_chofer,
                "bbox": [vx1, vy1, vx2, vy2],
                "placa_bbox": placa_bbox,
                "chofer_bbox": chofer_bbox,
                "foto_chofer": foto_chofer_b64,
                "foto_placa": foto_placa_b64
            })

        # Fallback: si no se detectó ningún vehículo completo (ej: acercamiento directo a placa impresa con celular)
        if len(vehiculos_detectados) == 0:
            plate_results = self.plate_model(frame, verbose=False)
            for p_res in plate_results:
                for p_box in p_res.boxes:
                    px1, py1, px2, py2 = map(int, p_box.xyxy[0])
                    p_conf = float(p_box.conf[0])
                    pad = 4
                    p_crop = frame[max(0, py1 - pad):min(h_orig, py2 + pad),
                                   max(0, px1 - pad):min(w_orig, px2 + pad)]
                    texto_placa, p_crop_eq, caracteres_limpios = self._leer_ocr_en_recorte(p_crop)
                    if len(texto_placa) >= 2:
                        foto_placa_b64 = None
                        if incluir_imagenes:
                            cv2.rectangle(display_frame, (px1, py1), (px2, py2), (0, 210, 0), 3)
                            self._dibujar_etiqueta(display_frame, f"PLACA: {texto_placa}", px1, py1 - 6, (0, 165, 0), 0.65)
                            _, buf_pl = cv2.imencode('.jpg', p_crop_eq)
                            foto_placa_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_pl).decode('utf-8')

                        detecciones_finales.append({
                            "tipo_vehiculo": "Vehiculo",
                            "color_vehiculo": "No determinado",
                            "confianza_vehiculo": 90.0,
                            "placa": texto_placa,
                            "confianza_placa": round(p_conf * 100, 1),
                            "es_sospechoso": False,
                            "alerta": None,
                            "tiene_chofer": False,
                            "bbox": [px1, py1, px2, py2],
                            "placa_bbox": [px1, py1, px2, py2],
                            "chofer_bbox": None,
                            "foto_chofer": None,
                            "foto_placa": foto_placa_b64
                        })
                        break

        # 3. Procesamiento de Peatones Solos en Carril (sin vehículo)
        for p in personas_detectadas:
            if not p["asociado"]:
                px1, py1, px2, py2 = p["box"]
                foto_p_b64 = None
                if incluir_imagenes:
                    p_crop = frame[max(0, py1):min(h_orig, py2), max(0, px1):min(w_orig, px2)]
                    if p_crop.size > 0:
                        _, buf_p = cv2.imencode('.jpg', p_crop)
                        foto_p_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_p).decode('utf-8')
                    cv2.rectangle(display_frame, (px1, py1), (px2, py2), (0, 0, 220), 2)
                    self._dibujar_etiqueta(display_frame, "PEATON EN CARRIL", px1, py1 - 4, (0, 0, 200), 0.50)

                alertas_activas.append("Peatón caminando por carril vehicular sin autorización")

                detecciones_finales.append({
                    "tipo_vehiculo": "Peaton",
                    "color_vehiculo": "No aplica",
                    "confianza_vehiculo": round(p["conf"] * 100, 1),
                    "placa": "PEATON",
                    "confianza_placa": 100.0,
                    "es_sospechoso": True,
                    "alerta": "PEATON_EN_CARRIL",
                    "tiene_chofer": True,
                    "bbox": [px1, py1, px2, py2],
                    "placa_bbox": None,
                    "chofer_bbox": [px1, py1, px2, py2],
                    "foto_chofer": foto_p_b64,
                    "foto_placa": None
                })

        # Priorizar detecciones con placa válida primero
        detecciones_finales.sort(key=lambda d: (0 if (d['placa'] not in ['SIN_PLACA', 'PEATON'] and not d['es_sospechoso']) else 1))

        foto_anotada_b64 = None
        if incluir_imagenes:
            _, buf_display = cv2.imencode('.jpg', display_frame)
            foto_anotada_b64 = "data:image/jpeg;base64," + base64.b64encode(buf_display).decode('utf-8')

        return {
            "status": "success",
            "frame_width": w_orig,
            "frame_height": h_orig,
            "total_detecciones": len(detecciones_finales),
            "total_vehiculos": len(vehiculos_detectados),
            "total_personas": len(personas_detectadas),
            "alertas": alertas_activas,
            "detecciones": detecciones_finales,
            "foto_anotada": foto_anotada_b64
        }

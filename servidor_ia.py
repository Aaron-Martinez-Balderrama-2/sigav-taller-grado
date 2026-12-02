#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
SIGAV-UAGRM | Microservicio de Inferencia IA (Flask API)
Punto de entrada de alta velocidad que delega en ia_engine.SIGAVDetector y VideoSimulationManager.
"""

import os
import sys
import base64
import threading
import cv2
import numpy as np
from flask import Flask, request, jsonify

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
if BASE_DIR not in sys.path:
    sys.path.append(BASE_DIR)

from ia_engine.detector import SIGAVDetector
from ia_engine.video_worker import VideoSimulationManager

app = Flask(__name__)
detector = SIGAVDetector(base_dir=BASE_DIR)
detector_lock = threading.Lock()
video_manager = VideoSimulationManager(detector=detector, detector_lock=detector_lock, base_dir=BASE_DIR)

@app.route('/health', methods=['GET'])
def health():
    return jsonify({
        "status": "ok",
        "service": "SIGAV-IA Engine v2 (Modular + TimelineVideoAnalyzer)",
        "models_loaded": True
    })

@app.route('/predict', methods=['POST'])
def predict():
    try:
        data = request.get_json(silent=True) or {}
        frame = None

        if 'foto_path' in data and data['foto_path']:
            path = data['foto_path']
            if not os.path.exists(path):
                alt_path = os.path.join(BASE_DIR, 'prueba_foto', os.path.basename(path))
                if os.path.exists(alt_path):
                    path = alt_path
            frame = cv2.imread(path)
            if frame is None:
                return jsonify({"status": "error", "message": f"No se pudo cargar la imagen desde {path}"}), 400

        elif 'foto_b64' in data and data['foto_b64']:
            raw_b64 = data['foto_b64']
            if ',' in raw_b64:
                raw_b64 = raw_b64.split(',', 1)[1]
            img_bytes = base64.b64decode(raw_b64)
            np_arr = np.frombuffer(img_bytes, np.uint8)
            frame = cv2.imdecode(np_arr, cv2.IMREAD_COLOR)
            if frame is None:
                return jsonify({"status": "error", "message": "No se pudo decodificar la imagen base64"}), 400

        elif 'file' in request.files:
            file = request.files['file']
            np_arr = np.frombuffer(file.read(), np.uint8)
            frame = cv2.imdecode(np_arr, cv2.IMREAD_COLOR)
            if frame is None:
                return jsonify({"status": "error", "message": "No se pudo decodificar el archivo subido"}), 400

        else:
            return jsonify({"status": "error", "message": "Envíe foto_path, foto_b64 o multipart 'file'"}), 400

        incluir_imagenes = bool(data.get('incluir_imagenes', True))
        with detector_lock:
            resultado = detector.procesar_frame(frame, incluir_imagenes=incluir_imagenes)
        return jsonify(resultado)

    except Exception as e:
        return jsonify({"status": "error", "message": str(e)}), 500

@app.route('/video_job/start', methods=['POST'])
def video_job_start():
    data = request.get_json(silent=True) or {}
    job_id = data.get('job_id')
    puerta = data.get('puerta') or 'Puerta Simulada'
    video_ingreso = data.get('video_ingreso')
    video_salida = data.get('video_salida')
    ciclo_continuo = bool(data.get('ciclo_continuo', True))
    callback_url = data.get('callback_url') or 'http://127.0.0.1:8080/api/registrar_acceso.php'

    if not job_id:
        return jsonify({"status": "error", "message": "Falta job_id"}), 400

    res = video_manager.start_job(
        job_id=job_id,
        puerta=puerta,
        video_ingreso=video_ingreso,
        video_salida=video_salida,
        ciclo_continuo=ciclo_continuo,
        callback_url=callback_url
    )
    code = 200 if res.get("status") == "success" else 400
    return jsonify(res), code

@app.route('/video_job/stop', methods=['POST'])
def video_job_stop():
    data = request.get_json(silent=True) or {}
    job_id = data.get('job_id')
    if not job_id:
        return jsonify({"status": "error", "message": "Falta job_id"}), 400
    stopped = video_manager.stop_job(job_id)
    return jsonify({"status": "success", "stopped": stopped})

@app.route('/video_job/status', methods=['GET'])
def video_job_status():
    job_id = request.args.get('job_id')
    return jsonify({"status": "success", "jobs": video_manager.get_status(job_id)})

if __name__ == '__main__':
    port = int(os.environ.get('PORT', 5005))
    print(f"[SIGAV IA] Servidor escuchando en http://0.0.0.0:{port}")
    app.run(host='0.0.0.0', port=port, debug=False, threaded=True)

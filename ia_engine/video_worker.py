#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
SIGAV-UAGRM | Worker de Pre-Análisis de Grabaciones (Timeline YOLOv8 + OCR)
Analiza videos de entrada y salida de forma densa con seguimiento espacial
Multi-Objeto (Track ID) y votación de consenso por placa, garantizando
1 vehículo físico = 1 único evento consolidado con su mejor lectura.
"""

import os
import time
import json
import math
import base64
import threading
import cv2

GENERIC_TAGS = {"SIN_PLACA", "PEATON", "BICICLETA", ""}


def _vehicle_family(tipo):
    t = str(tipo or "").lower()
    if "moto" in t:
        return "moto"
    if "bici" in t:
        return "bici"
    if "peat" in t or "person" in t:
        return "peaton"
    return "4w"


def _bbox_area(box):
    if not box or len(box) < 4:
        return 0.0
    return max(0.0, float(box[2] - box[0])) * max(0.0, float(box[3] - box[1]))


def _bbox_center(box):
    return ((box[0] + box[2]) * 0.5, (box[1] + box[3]) * 0.5)


def _bbox_iou(a, b):
    if not a or not b or len(a) < 4 or len(b) < 4:
        return 0.0
    ix1 = max(a[0], b[0])
    iy1 = max(a[1], b[1])
    ix2 = min(a[2], b[2])
    iy2 = min(a[3], b[3])
    inter = max(0.0, float(ix2 - ix1)) * max(0.0, float(iy2 - iy1))
    if inter <= 0.0:
        return 0.0
    union = _bbox_area(a) + _bbox_area(b) - inter
    return (inter / union) if union > 0.0 else 0.0


def _levenshtein(a, b):
    if a == b:
        return 0
    la, lb = len(a), len(b)
    if la == 0:
        return lb
    if lb == 0:
        return la
    prev = list(range(lb + 1))
    for i, ca in enumerate(a, start=1):
        curr = [i]
        for j, cb in enumerate(b, start=1):
            cost = 0 if ca == cb else 1
            curr.append(min(curr[j - 1] + 1, prev[j] + 1, prev[j - 1] + cost))
        prev = curr
    return prev[-1]


def _dedup_frame_detections(dets):
    """Elimina detecciones duplicadas sobre el mismo vehículo dentro de un cuadro."""
    if not dets:
        return []

    def sort_key(d):
        placa = str(d.get("placa") or "")
        readable = 1 if placa not in GENERIC_TAGS else 0
        conf_p = float(d.get("confianza_placa") or 0.0)
        conf_v = float(d.get("confianza_vehiculo") or 0.0)
        area = _bbox_area(d.get("bbox"))
        return (readable, conf_p, conf_v, area)

    ordered = sorted(dets, key=sort_key, reverse=True)
    kept = []
    for d in ordered:
        box = d.get("bbox")
        fam = _vehicle_family(d.get("tipo_vehiculo"))
        if box and any(
            k.get("bbox") and _vehicle_family(k.get("tipo_vehiculo")) == fam and _bbox_iou(k["bbox"], box) >= 0.55
            for k in kept
        ):
            continue
        kept.append(d)
    return kept


def _predict_box(track, t):
    hist = track["box_hist"]
    if len(hist) < 2:
        return track["last_box"]
    t1, b1 = hist[-2]
    t2, b2 = hist[-1]
    span = t2 - t1
    if span <= 1e-3:
        return b2
    dt = min(0.85, max(0.0, t - t2))
    c1x, c1y = _bbox_center(b1)
    c2x, c2y = _bbox_center(b2)
    vx = (c2x - c1x) / span
    vy = (c2y - c1y) / span
    return [b2[0] + vx * dt, b2[1] + vy * dt, b2[2] + vx * dt, b2[3] + vy * dt]


def _score_plate_consensus(track_obs, frame_area):
    """Consolida todas las lecturas de un track y elige la placa ganadora + mejor cuadro."""
    readable_obs = [
        o for o in track_obs
        if str(o.get("placa") or "") not in GENERIC_TAGS and len(str(o.get("placa") or "")) >= 3
    ]

    norm_denom = max(1.0, frame_area * 0.25)

    if not readable_obs:
        tag_weights = {}
        for o in track_obs:
            p = str(o.get("placa") or "SIN_PLACA")
            tag_weights[p] = tag_weights.get(p, 0.0) + max(1.0, o.get("area", 1.0))
        fallback_tag = max(tag_weights.items(), key=lambda kv: kv[1])[0] if tag_weights else "SIN_PLACA"
        matching = [o for o in track_obs if str(o.get("placa") or "SIN_PLACA") == fallback_tag] or track_obs
        best_obs = max(matching, key=lambda o: (o.get("area", 0.0), o.get("conf_veh", 0.0)))
        return fallback_tag, best_obs

    unique_plates = {o["placa"] for o in readable_obs}
    best_plate = None
    best_score = -1.0

    for p in unique_plates:
        obs_p = [o for o in readable_obs if o["placa"] == p]
        count = len(obs_p)
        near_matches = sum(1 for o in readable_obs if o["placa"] != p and _levenshtein(p, o["placa"]) <= 1)
        avg_conf = sum(o["conf_placa"] for o in obs_p) / count
        max_area_norm = min(1.0, max(o["area"] for o in obs_p) / norm_denom)
        plen = len(p)
        len_bonus = 1.25 if 5 <= plen <= 7 else (1.0 if plen in (4, 8) else 0.40)
        has_digit = any(c.isdigit() for c in p)
        has_alpha = any(c.isalpha() for c in p)
        fmt_bonus = 1.20 if (has_digit and has_alpha and 5 <= plen <= 7) else 1.0

        score = (
            (count + 0.35 * near_matches)
            * (max(avg_conf, 30.0) / 100.0)
            * len_bonus
            * fmt_bonus
            * (0.70 + 0.30 * max_area_norm)
        )
        if score > best_score:
            best_score = score
            best_plate = p

    winning_obs = [o for o in readable_obs if o["placa"] == best_plate]
    best_obs = max(
        winning_obs,
        key=lambda o: o["conf_placa"] * (0.5 + 0.5 * min(1.0, o["area"] / norm_denom))
    )
    return best_plate, best_obs


class VideoSimulationManager:
    def __init__(self, detector, detector_lock, base_dir):
        self.detector = detector
        self.detector_lock = detector_lock
        self.base_dir = os.path.realpath(base_dir)
        self._jobs = {}
        self._lock = threading.Lock()

    def _resolve_video_path(self, rel_or_abs_path):
        if not rel_or_abs_path:
            return None
        candidate = rel_or_abs_path if os.path.isabs(rel_or_abs_path) else os.path.join(self.base_dir, rel_or_abs_path)
        resolved = os.path.realpath(candidate)
        if not resolved.startswith(self.base_dir):
            return None
        return resolved if os.path.exists(resolved) else None

    @staticmethod
    def _save_b64_jpeg(raw_b64, dest_path):
        if not raw_b64:
            return ""
        try:
            payload = str(raw_b64).strip()
            if "," in payload:
                payload = payload.split(",", 1)[1]
            binary = base64.b64decode(payload)
            if not binary:
                return ""
            with open(dest_path, "wb") as f:
                f.write(binary)
            return os.path.basename(dest_path)
        except Exception:
            return ""

    def start_job(self, job_id, puerta, video_ingreso, video_salida, ciclo_continuo=True,
                  callback_url="http://127.0.0.1:8080/api/registrar_acceso.php"):
        job_key = str(job_id)
        self.stop_job(job_key)

        path_ing = self._resolve_video_path(video_ingreso)
        path_sal = self._resolve_video_path(video_salida)
        if not path_ing and not path_sal:
            return {"status": "error", "message": "No se encontraron archivos de video válidos en el servidor."}

        stop_event = threading.Event()
        state = {
            "job_id": job_key,
            "puerta": puerta,
            "ciclo_continuo": bool(ciclo_continuo),
            "estado": "ANALIZANDO",
            "fase_actual": "ingreso" if path_ing else "salida",
            "progreso_pct": 0,
            "frames_procesados": 0,
            "frames_totales": 0,
            "total_detecciones": 0,
            "eventos_ingreso": 0,
            "eventos_salida": 0,
            "timeline_file": f"timeline_{job_key}.json",
            "ultimo_evento": "Iniciando pre-análisis YOLOv8 + OCR...",
            "actualizado_en": time.strftime("%Y-%m-%d %H:%M:%S"),
            "stop_event": stop_event,
        }

        with self._lock:
            self._jobs[job_key] = state

        t = threading.Thread(
            target=self._analyze_job,
            args=(job_key, puerta, path_ing, path_sal, stop_event),
            daemon=True
        )
        t.start()
        return {"status": "success", "job_id": job_key, "estado": "ANALIZANDO"}

    def stop_job(self, job_id):
        job_key = str(job_id)
        with self._lock:
            job = self._jobs.get(job_key)
            if job:
                job["stop_event"].set()
                if job.get("estado") == "ANALIZANDO":
                    job["estado"] = "DETENIDO"
                job["actualizado_en"] = time.strftime("%Y-%m-%d %H:%M:%S")
                return True
        return False

    def get_status(self, job_id=None):
        with self._lock:
            if job_id is not None:
                job = self._jobs.get(str(job_id))
                if not job:
                    return None
                return {k: v for k, v in job.items() if k != "stop_event"}
            return {
                k: {ik: iv for ik, iv in v.items() if ik != "stop_event"}
                for k, v in self._jobs.items()
            }

    def _update_state(self, job_key, **kwargs):
        with self._lock:
            job = self._jobs.get(job_key)
            if job:
                job.update(kwargs)
                job["actualizado_en"] = time.strftime("%Y-%m-%d %H:%M:%S")

    def _empty_phase(self):
        return {
            "width": 0,
            "height": 0,
            "fps": 25.0,
            "duration": 0.0,
            "sample_step_sec": 0.25,
            "frames": [],
            "events": [],
        }

    def _associate_tracks(self, tracks, frame_dets, frame_out_idx, t, frame, next_track_id, frame_area):
        active_indices = [
            ti for ti, tr in enumerate(tracks)
            if (t - tr["last_t"]) <= 0.85
        ]

        candidates = []
        for ti in active_indices:
            tr = tracks[ti]
            pred_box = _predict_box(tr, t)
            pred_cx, pred_cy = _bbox_center(pred_box)
            tr_w = max(1.0, float(tr["last_box"][2] - tr["last_box"][0]))
            tr_h = max(1.0, float(tr["last_box"][3] - tr["last_box"][1]))

            for di, det in enumerate(frame_dets):
                box = det.get("bbox")
                if not box or tr["family"] != _vehicle_family(det.get("tipo_vehiculo")):
                    continue
                iou = max(_bbox_iou(tr["last_box"], box), _bbox_iou(pred_box, box))
                det_cx, det_cy = _bbox_center(box)
                det_w = max(1.0, float(box[2] - box[0]))
                det_h = max(1.0, float(box[3] - box[1]))
                scale = max(det_w, det_h, tr_w, tr_h, 1.0)
                norm_dist = math.hypot(det_cx - pred_cx, det_cy - pred_cy) / scale

                if iou >= 0.12 or norm_dist <= 0.65:
                    candidates.append((iou - 0.5 * norm_dist, ti, di))

        candidates.sort(key=lambda item: item[0], reverse=True)
        used_tracks = set()
        used_dets = set()
        det_to_track = {}

        for _, ti, di in candidates:
            if ti in used_tracks or di in used_dets:
                continue
            used_tracks.add(ti)
            used_dets.add(di)
            det_to_track[di] = tracks[ti]

        norm_denom = max(1.0, frame_area * 0.25)
        for di, det in enumerate(frame_dets):
            box = det.get("bbox")
            if not box:
                continue
            area = _bbox_area(box)
            placa = str(det.get("placa") or "SIN_PLACA")
            conf_p = float(det.get("confianza_placa") or 0.0)
            conf_v = float(det.get("confianza_vehiculo") or 0.0)

            tr = det_to_track.get(di)
            if tr is None:
                tr = {
                    "id": next_track_id,
                    "family": _vehicle_family(det.get("tipo_vehiculo")),
                    "last_t": t,
                    "last_box": list(box),
                    "box_hist": [(t, list(box))],
                    "obs": [],
                    "plate_frames": {},
                    "best_any_frame": None,
                }
                tracks.append(tr)
                next_track_id += 1
            else:
                tr["last_t"] = t
                tr["last_box"] = list(box)
                tr["box_hist"].append((t, list(box)))
                if len(tr["box_hist"]) > 3:
                    tr["box_hist"] = tr["box_hist"][-3:]

            tr["obs"].append({
                "t": t,
                "placa": placa,
                "conf_placa": conf_p,
                "conf_veh": conf_v,
                "tipo": det.get("tipo_vehiculo", "Vehiculo"),
                "color": det.get("color_vehiculo", ""),
                "area": area,
                "bbox": list(box),
                "frame_out_idx": frame_out_idx,
                "det_out_idx": di,
            })

            obs_quality = conf_p * (0.5 + 0.5 * min(1.0, area / norm_denom))
            if placa not in GENERIC_TAGS:
                existing_pf = tr["plate_frames"].get(placa)
                if existing_pf is not None:
                    if obs_quality > existing_pf[0]:
                        tr["plate_frames"][placa] = (obs_quality, t, frame.copy())
                elif len(tr["plate_frames"]) < 6:
                    tr["plate_frames"][placa] = (obs_quality, t, frame.copy())

            best_any = tr["best_any_frame"]
            if best_any is None or area > best_any[0]:
                tr["best_any_frame"] = (area, t, frame.copy())

        return next_track_id

    def _analyze_single_video(self, job_key, path, sentido, stop_event, progress_offset, progress_span, evidencias_dir):
        if not path or stop_event.is_set():
            return self._empty_phase()

        self._update_state(job_key, fase_actual=sentido, ultimo_evento=f"Abriendo video de {sentido}...")
        cap = cv2.VideoCapture(path)
        if not cap.isOpened():
            self._update_state(job_key, ultimo_evento=f"No se pudo abrir video de {sentido}")
            return self._empty_phase()

        frames_out = []
        tracks = []
        next_track_id = 1
        frame_idx = 0
        sampled = 0
        fps = 25.0
        w = 0
        h = 0
        step_frames = 1

        try:
            fps = cap.get(cv2.CAP_PROP_FPS)
            if not fps or fps <= 1 or fps > 120:
                fps = 25.0
            total_frames = int(cap.get(cv2.CAP_PROP_FRAME_COUNT) or 0)
            w = int(cap.get(cv2.CAP_PROP_FRAME_WIDTH) or 0)
            h = int(cap.get(cv2.CAP_PROP_FRAME_HEIGHT) or 0)

            step_frames = max(1, int(round(fps * 0.25)))
            if total_frames > 0 and (total_frames / step_frames) > 120:
                step_frames = max(1, int(math.ceil(total_frames / 120.0)))
            est_samples = max(1, int(math.ceil(total_frames / step_frames))) if total_frames > 0 else 60

            while not stop_event.is_set():
                if frame_idx % step_frames == 0:
                    ret, frame = cap.read()
                    if not ret or frame is None:
                        break
                    if w == 0 or h == 0:
                        h, w = frame.shape[:2]

                    sampled += 1
                    t = round(frame_idx / fps, 3)

                    with self.detector_lock:
                        res = self.detector.procesar_frame(frame, incluir_imagenes=False)

                    dets = _dedup_frame_detections(res.get("detecciones") or [])
                    frame_dets = [
                        {
                            "tipo_vehiculo": d.get("tipo_vehiculo", "Vehiculo"),
                            "color_vehiculo": d.get("color_vehiculo", ""),
                            "confianza_vehiculo": d.get("confianza_vehiculo", 0),
                            "placa": d.get("placa", ""),
                            "confianza_placa": d.get("confianza_placa", 0),
                            "es_sospechoso": bool(d.get("es_sospechoso", False)),
                            "tiene_chofer": bool(d.get("tiene_chofer", False)),
                            "bbox": d.get("bbox"),
                            "placa_bbox": d.get("placa_bbox"),
                            "chofer_bbox": d.get("chofer_bbox"),
                        }
                        for d in dets
                    ]
                    frame_out_idx = len(frames_out)
                    frames_out.append({"t": t, "detecciones": frame_dets})

                    if frame_dets:
                        frame_area = max(1, w * h)
                        next_track_id = self._associate_tracks(
                            tracks, frame_dets, frame_out_idx, t, frame, next_track_id, frame_area
                        )

                    pct = min(progress_offset + progress_span, int(progress_offset + (sampled / est_samples) * progress_span))
                    self._update_state(
                        job_key,
                        progreso_pct=pct,
                        frames_procesados=sampled,
                        frames_totales=est_samples,
                        ultimo_evento=f"Analizando {sentido} ({sampled}/{est_samples} cuadros)..."
                    )
                else:
                    if not cap.grab():
                        break
                frame_idx += 1
        finally:
            cap.release()

        if stop_event.is_set():
            return None

        frame_area = max(1, w * h)
        finalized = []
        for tr in tracks:
            winning_placa, best_obs = _score_plate_consensus(tr["obs"], frame_area)

            if len(frames_out) >= 4 and len(tr["obs"]) < 2 and winning_placa == "SIN_PLACA":
                continue

            tipo_weights = {}
            color_weights = {}
            for o in tr["obs"]:
                wt = max(1.0, o["area"])
                tp = o.get("tipo") or "Vehiculo"
                cl = o.get("color") or ""
                tipo_weights[tp] = tipo_weights.get(tp, 0.0) + wt
                if cl and cl != "No aplica":
                    color_weights[cl] = color_weights.get(cl, 0.0) + wt
                det_ref = frames_out[o["frame_out_idx"]]["detecciones"][o["det_out_idx"]]
                det_ref["track_id"] = tr["id"]
                if winning_placa not in GENERIC_TAGS and (det_ref.get("placa_bbox") or det_ref.get("placa") != "SIN_PLACA"):
                    det_ref["placa"] = winning_placa

            winning_tipo = max(tipo_weights.items(), key=lambda kv: kv[1])[0] if tipo_weights else "Vehiculo"
            winning_color = max(color_weights.items(), key=lambda kv: kv[1])[0] if color_weights else (best_obs.get("color") or "")

            pf = tr["plate_frames"].get(winning_placa) or tr["best_any_frame"]
            if pf is None:
                continue
            finalized.append({
                "t": best_obs["t"],
                "placa": winning_placa,
                "tipo": winning_tipo,
                "color": winning_color,
                "conf": best_obs["conf_placa"],
                "bbox": best_obs["bbox"],
                "frame": pf[2],
            })

        finalized.sort(key=lambda ev: ev["t"])

        # Red de seguridad: si dos tracks generan la misma placa legible dentro de 3.0s, conservar el mejor
        deduped_events = []
        for ev in finalized:
            p = ev["placa"]
            if p not in GENERIC_TAGS:
                conflict = next(
                    (idx_prev for idx_prev, prev in enumerate(deduped_events)
                     if prev["placa"] == p and abs(ev["t"] - prev["t"]) <= 3.0),
                    None
                )
                if conflict is not None:
                    if ev["conf"] > deduped_events[conflict]["conf"]:
                        deduped_events[conflict] = ev
                    continue
            deduped_events.append(ev)

        deduped_events = deduped_events[:30]

        os.makedirs(evidencias_dir, exist_ok=True)
        events_out = []
        for idx, ev in enumerate(deduped_events, start=1):
            if stop_event.is_set():
                return None
            with self.detector_lock:
                res_ev = self.detector.procesar_frame(ev["frame"], incluir_imagenes=True)
            dets_ev = res_ev.get("detecciones") or []
            det_match = None
            if dets_ev:
                det_match = max(dets_ev, key=lambda d: _bbox_iou(ev["bbox"], d.get("bbox")))

            f_pan = self._save_b64_jpeg(
                res_ev.get("foto_anotada"),
                os.path.join(evidencias_dir, f"sim_j{job_key}_{sentido}_{idx}_pan.jpg")
            )
            f_pla = self._save_b64_jpeg(
                det_match.get("foto_placa") if det_match else "",
                os.path.join(evidencias_dir, f"sim_j{job_key}_{sentido}_{idx}_pla.jpg")
            )
            f_cho = self._save_b64_jpeg(
                det_match.get("foto_chofer") if det_match else "",
                os.path.join(evidencias_dir, f"sim_j{job_key}_{sentido}_{idx}_cho.jpg")
            )

            events_out.append({
                "idx": idx,
                "t": ev["t"],
                "sentido": sentido,
                "placa": ev["placa"],
                "tipo_vehiculo": ev["tipo"],
                "color_vehiculo": ev["color"],
                "confianza": ev["conf"],
                "evidencia_foto": f_pan,
                "evidencia_placa": f_pla,
                "evidencia_chofer": f_cho,
            })

        duration = round((frame_idx / fps), 3) if frame_idx > 0 else 0.0
        return {
            "width": w,
            "height": h,
            "fps": round(fps, 2),
            "duration": duration,
            "sample_step_sec": round(step_frames / fps, 3),
            "frames": frames_out,
            "events": events_out,
        }

    def _analyze_job(self, job_key, puerta, path_ing, path_sal, stop_event):
        evidencias_dir = os.path.join(self.base_dir, "sigav-web", "assets", "img", "evidencias")
        grabaciones_dir = os.path.join(self.base_dir, "sigav-web", "uploads", "grabaciones")
        os.makedirs(grabaciones_dir, exist_ok=True)

        try:
            ing_data = self._analyze_single_video(job_key, path_ing, "ingreso", stop_event, 0, 50, evidencias_dir)
            if ing_data is None or stop_event.is_set():
                self._update_state(job_key, estado="DETENIDO", ultimo_evento="Análisis cancelado por el usuario.")
                return

            sal_data = self._analyze_single_video(job_key, path_sal, "salida", stop_event, 50, 50, evidencias_dir)
            if sal_data is None or stop_event.is_set():
                self._update_state(job_key, estado="DETENIDO", ultimo_evento="Análisis cancelado por el usuario.")
                return

            timeline_doc = {
                "job_id": job_key,
                "puerta": puerta,
                "generated_at": time.strftime("%Y-%m-%d %H:%M:%S"),
                "ingreso": ing_data,
                "salida": sal_data,
            }

            final_path = os.path.join(grabaciones_dir, f"timeline_{job_key}.json")
            tmp_path = final_path + ".tmp"
            with open(tmp_path, "w", encoding="utf-8") as f:
                json.dump(timeline_doc, f, ensure_ascii=False, separators=(",", ":"))
            os.replace(tmp_path, final_path)

            ev_in = len(ing_data.get("events", []))
            ev_out = len(sal_data.get("events", []))
            self._update_state(
                job_key,
                estado="LISTO",
                progreso_pct=100,
                eventos_ingreso=ev_in,
                eventos_salida=ev_out,
                total_detecciones=ev_in + ev_out,
                ultimo_evento=f"Análisis listo: {ev_in} entrada(s) y {ev_out} salida(s) detectadas"
            )
        except Exception as e:
            self._update_state(job_key, estado="ERROR", ultimo_evento=f"Error en pre-análisis: {e}")

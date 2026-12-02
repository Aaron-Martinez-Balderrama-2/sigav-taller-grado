"""
SIGAV-UAGRM | Motor Central de Inteligencia Artificial
"""
from .detector import SIGAVDetector
from .color import detectar_color_vehiculo
from .video_worker import VideoSimulationManager

__all__ = ['SIGAVDetector', 'detectar_color_vehiculo', 'VideoSimulationManager']

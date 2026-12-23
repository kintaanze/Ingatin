<template>
    <svg viewBox="0 0 210 150" class="robot-illustration h-[136px] w-[190px]" role="img" aria-label="Ilustrasi robot pengingat">
        <ellipse class="robot-shadow" cx="106" cy="135" rx="76" ry="9" fill="#EEE8FF" />
        <g class="robot-body">
            <path d="M105 23V10" stroke="#9A7DF1" stroke-width="5" stroke-linecap="round" />
            <circle class="robot-antenna" cx="105" cy="8" r="6" fill="#9A7DF1" />
            <path d="M53 53c0-16 13-29 29-29h46c16 0 29 13 29 29v34c0 16-13 29-29 29H82c-16 0-29-13-29-29V53Z" fill="#EEE8FF" />
            <path d="M65 56c0-12 10-22 22-22h40c12 0 22 10 22 22v29c0 12-10 22-22 22H87c-12 0-22-10-22-22V56Z" fill="#33254D" />
            <path class="robot-arm robot-arm-left" d="M42 61v22" stroke="#A58AF7" stroke-width="8" stroke-linecap="round" />
            <path class="robot-arm robot-arm-right" d="M168 61v22" stroke="#A58AF7" stroke-width="8" stroke-linecap="round" />
            <path class="robot-eyes" d="M83 64h12M117 64h12" stroke="#EEE8FF" stroke-width="6" stroke-linecap="round" />
            <path d="M99 97h12" stroke="#A58AF7" stroke-width="4" stroke-linecap="round" />
        </g>
        <path class="robot-sparkles" d="M35 44v11M29 49.5h12M177 47v11M171 52.5h12" stroke="#B6A1FF" stroke-width="2.5" stroke-linecap="round" />
    </svg>
</template>

<style scoped>
.robot-shadow {
    transform-box: fill-box;
    transform-origin: center;
    animation: shadow-pulse 2.8s ease-in-out infinite;
}

.robot-body {
    transform-box: fill-box;
    transform-origin: center bottom;
    animation: robot-float 2.8s ease-in-out infinite;
}

.robot-antenna {
    transform-box: fill-box;
    transform-origin: center bottom;
    animation: antenna-wiggle 2.8s ease-in-out infinite;
}

.robot-arm {
    transform-box: fill-box;
    transform-origin: center top;
    animation: arm-wave 2.8s ease-in-out infinite;
}

.robot-arm-right {
    animation-delay: -1.4s;
}

.robot-eyes {
    transform-box: fill-box;
    transform-origin: center;
    animation: robot-blink 5s ease-in-out infinite;
}

.robot-sparkles {
    animation: sparkle 2.8s ease-in-out infinite;
}

@keyframes robot-float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-5px); }
}

@keyframes shadow-pulse {
    0%, 100% { transform: scaleX(1); opacity: 0.9; }
    50% { transform: scaleX(0.88); opacity: 0.55; }
}

@keyframes antenna-wiggle {
    0%, 100% { transform: rotate(0); }
    45%, 55% { transform: rotate(12deg); }
}

@keyframes arm-wave {
    0%, 100% { transform: rotate(0); }
    50% { transform: rotate(12deg); }
}

@keyframes robot-blink {
    0%, 44%, 48%, 100% { transform: scaleY(1); }
    46% { transform: scaleY(0.08); }
}

@keyframes sparkle {
    0%, 100% { opacity: 0.55; }
    50% { opacity: 1; }
}

@media (prefers-reduced-motion: reduce) {
    .robot-shadow,
    .robot-body,
    .robot-antenna,
    .robot-arm,
    .robot-eyes,
    .robot-sparkles {
        animation: none;
    }
}
</style>

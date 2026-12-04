import React from 'react';

type BrandLogoProps = {
  size?: number;
};

export const BrandLogo: React.FC<BrandLogoProps> = ({ size = 40 }) => (
  <svg
    width={size}
    height={size}
    viewBox="0 0 48 48"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    style={{ flexShrink: 0 }}
  >
    <rect x="2" y="2" width="44" height="44" rx="12" fill="var(--accent)" />
    <path
      d="M14 17.5C14 15.0147 16.0147 13 18.5 13H29.5C31.9853 13 34 15.0147 34 17.5V26.5C34 28.9853 31.9853 31 29.5 31H21.2L15.6 35.2C14.8 35.8 14 35.2 14 34.2V17.5Z"
      fill="white"
    />
    <path
      d="M19.5 22.2L22.5 25.2L28.8 18.8"
      stroke="var(--accent)"
      strokeWidth="2.8"
      strokeLinecap="round"
      strokeLinejoin="round"
    />
  </svg>
);

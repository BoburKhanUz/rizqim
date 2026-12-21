// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'v1_landing_visits_request_body.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

V1LandingVisitsRequestBody _$V1LandingVisitsRequestBodyFromJson(
  Map<String, dynamic> json,
) => V1LandingVisitsRequestBody(
  path: json['path'] as String?,
  utmSource: json['utm_source'] as String?,
  utmMedium: json['utm_medium'] as String?,
  utmCampaign: json['utm_campaign'] as String?,
  ref: json['ref'] as String?,
  lang: json['lang'] as String?,
);

Map<String, dynamic> _$V1LandingVisitsRequestBodyToJson(
  V1LandingVisitsRequestBody instance,
) => <String, dynamic>{
  'path': instance.path,
  'utm_source': instance.utmSource,
  'utm_medium': instance.utmMedium,
  'utm_campaign': instance.utmCampaign,
  'ref': instance.ref,
  'lang': instance.lang,
};

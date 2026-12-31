// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'photos4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Photos4 _$Photos4FromJson(Map<String, dynamic> json) => Photos4(
  n: (json['n'] as num).toInt(),
  status: MenuImportPhotoStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : MenuImportPhotoFailure.fromJson(json['reason'] as String),
  dishes: (json['dishes'] as num).toInt(),
  width: (json['width'] as num).toInt(),
  height: (json['height'] as num).toInt(),
);

Map<String, dynamic> _$Photos4ToJson(Photos4 instance) => <String, dynamic>{
  'n': instance.n,
  'status': instance.status,
  'reason': instance.reason,
  'dishes': instance.dishes,
  'width': instance.width,
  'height': instance.height,
};

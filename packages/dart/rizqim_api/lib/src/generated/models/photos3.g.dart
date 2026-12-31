// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'photos3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Photos3 _$Photos3FromJson(Map<String, dynamic> json) => Photos3(
  n: (json['n'] as num).toInt(),
  status: MenuImportPhotoStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : MenuImportPhotoFailure.fromJson(json['reason'] as String),
  dishes: (json['dishes'] as num).toInt(),
  width: (json['width'] as num).toInt(),
  height: (json['height'] as num).toInt(),
);

Map<String, dynamic> _$Photos3ToJson(Photos3 instance) => <String, dynamic>{
  'n': instance.n,
  'status': instance.status,
  'reason': instance.reason,
  'dishes': instance.dishes,
  'width': instance.width,
  'height': instance.height,
};

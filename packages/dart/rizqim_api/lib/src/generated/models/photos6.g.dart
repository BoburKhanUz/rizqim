// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'photos6.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Photos6 _$Photos6FromJson(Map<String, dynamic> json) => Photos6(
  n: (json['n'] as num).toInt(),
  status: MenuImportPhotoStatus.fromJson(json['status'] as String),
  reason: json['reason'] == null
      ? null
      : MenuImportPhotoFailure.fromJson(json['reason'] as String),
  dishes: (json['dishes'] as num).toInt(),
  width: (json['width'] as num).toInt(),
  height: (json['height'] as num).toInt(),
);

Map<String, dynamic> _$Photos6ToJson(Photos6 instance) => <String, dynamic>{
  'n': instance.n,
  'status': instance.status,
  'reason': instance.reason,
  'dishes': instance.dishes,
  'width': instance.width,
  'height': instance.height,
};

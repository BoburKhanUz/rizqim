// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'active_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ActiveCount _$ActiveCountFromJson(Map<String, dynamic> json) => ActiveCount(
  absolute: (json['absolute'] as num).toInt(),
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$ActiveCountToJson(ActiveCount instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'canceled_count.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CanceledCount _$CanceledCountFromJson(Map<String, dynamic> json) =>
    CanceledCount(
      absolute: (json['absolute'] as num).toInt(),
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$CanceledCountToJson(CanceledCount instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };

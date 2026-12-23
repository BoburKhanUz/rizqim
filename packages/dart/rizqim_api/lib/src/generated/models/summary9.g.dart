// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary9 _$Summary9FromJson(Map<String, dynamic> json) => Summary9(
  count: (json['count'] as num).toInt(),
  negative: (json['negative'] as num).toInt(),
  value: json['value'] as String?,
  unpriced: (json['unpriced'] as num?)?.toInt(),
);

Map<String, dynamic> _$Summary9ToJson(Summary9 instance) => <String, dynamic>{
  'count': instance.count,
  'negative': instance.negative,
  'value': instance.value,
  'unpriced': instance.unpriced,
};

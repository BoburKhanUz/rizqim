// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data504.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data504 _$Data504FromJson(Map<String, dynamic> json) => Data504(
  shiftUuid: json['shift_uuid'] as String?,
  businessDate: json['business_date'] as String,
  ownOnly: json['own_only'] as bool,
  summary: Summary19.fromJson(json['summary'] as Map<String, dynamic>),
  tips: (json['tips'] as List<dynamic>)
      .map((e) => Tips17.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data504ToJson(Data504 instance) => <String, dynamic>{
  'shift_uuid': instance.shiftUuid,
  'business_date': instance.businessDate,
  'own_only': instance.ownOnly,
  'summary': instance.summary,
  'tips': instance.tips,
};

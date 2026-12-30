// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data509.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data509 _$Data509FromJson(Map<String, dynamic> json) => Data509(
  shiftUuid: json['shift_uuid'] as String?,
  businessDate: json['business_date'] as String,
  ownOnly: json['own_only'] as bool,
  summary: Summary19.fromJson(json['summary'] as Map<String, dynamic>),
  tips: (json['tips'] as List<dynamic>)
      .map((e) => Tips18.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data509ToJson(Data509 instance) => <String, dynamic>{
  'shift_uuid': instance.shiftUuid,
  'business_date': instance.businessDate,
  'own_only': instance.ownOnly,
  'summary': instance.summary,
  'tips': instance.tips,
};

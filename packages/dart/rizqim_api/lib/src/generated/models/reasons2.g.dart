// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'reasons2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Reasons2 _$Reasons2FromJson(Map<String, dynamic> json) => Reasons2(
  value: CancelReason.fromJson(json['value'] as String?),
  label: json['label'] as String,
);

Map<String, dynamic> _$Reasons2ToJson(Reasons2 instance) => <String, dynamic>{
  'value': instance.value,
  'label': instance.label,
};

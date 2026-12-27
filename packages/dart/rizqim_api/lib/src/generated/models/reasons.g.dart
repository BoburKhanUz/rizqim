// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'reasons.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Reasons _$ReasonsFromJson(Map<String, dynamic> json) => Reasons(
  value: CancelReason.fromJson(json['value'] as String?),
  label: json['label'] as String,
);

Map<String, dynamic> _$ReasonsToJson(Reasons instance) => <String, dynamic>{
  'value': instance.value,
  'label': instance.label,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup10 _$Pickup10FromJson(Map<String, dynamic> json) => Pickup10(
  minLeadMinutes: (json['min_lead_minutes'] as num).toInt(),
  slotMinutes: (json['slot_minutes'] as num).toInt(),
  maxDaysAhead: (json['max_days_ahead'] as num).toInt(),
  prepMinutes: (json['prep_minutes'] as num).toInt(),
);

Map<String, dynamic> _$Pickup10ToJson(Pickup10 instance) => <String, dynamic>{
  'min_lead_minutes': instance.minLeadMinutes,
  'slot_minutes': instance.slotMinutes,
  'max_days_ahead': instance.maxDaysAhead,
  'prep_minutes': instance.prepMinutes,
};

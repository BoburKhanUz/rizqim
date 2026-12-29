// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup7 _$Pickup7FromJson(Map<String, dynamic> json) => Pickup7(
  minLeadMinutes: (json['min_lead_minutes'] as num).toInt(),
  slotMinutes: (json['slot_minutes'] as num).toInt(),
  maxDaysAhead: (json['max_days_ahead'] as num).toInt(),
  prepMinutes: (json['prep_minutes'] as num).toInt(),
);

Map<String, dynamic> _$Pickup7ToJson(Pickup7 instance) => <String, dynamic>{
  'min_lead_minutes': instance.minLeadMinutes,
  'slot_minutes': instance.slotMinutes,
  'max_days_ahead': instance.maxDaysAhead,
  'prep_minutes': instance.prepMinutes,
};

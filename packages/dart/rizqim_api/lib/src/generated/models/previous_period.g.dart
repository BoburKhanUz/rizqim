// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'previous_period.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PreviousPeriod _$PreviousPeriodFromJson(Map<String, dynamic> json) =>
    PreviousPeriod(
      from: json['from'] as String,
      to: json['to'] as String,
      days: (json['days'] as num).toInt(),
      timezone: json['timezone'] as String,
      basis: json['basis'] as String,
    );

Map<String, dynamic> _$PreviousPeriodToJson(PreviousPeriod instance) =>
    <String, dynamic>{
      'from': instance.from,
      'to': instance.to,
      'days': instance.days,
      'timezone': instance.timezone,
      'basis': instance.basis,
    };

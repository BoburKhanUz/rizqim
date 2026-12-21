// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'months.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Months _$MonthsFromJson(Map<String, dynamic> json) => Months(
  month: json['month'] as String,
  newValue: (json['new'] as num?)?.toInt(),
  returning: (json['returning'] as num?)?.toInt(),
  active: (json['active'] as num).toInt(),
  returned30d: json['returned_30d'] as String?,
  complete: json['complete'] as bool,
);

Map<String, dynamic> _$MonthsToJson(Months instance) => <String, dynamic>{
  'month': instance.month,
  'new': instance.newValue,
  'returning': instance.returning,
  'active': instance.active,
  'returned_30d': instance.returned30d,
  'complete': instance.complete,
};

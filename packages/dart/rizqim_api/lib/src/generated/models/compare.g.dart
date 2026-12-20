// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'compare.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Compare _$CompareFromJson(Map<String, dynamic> json) => Compare(
  previousDay: PreviousDay.fromJson(
    json['previous_day'] as Map<String, dynamic>,
  ),
  previousWeek: PreviousWeek.fromJson(
    json['previous_week'] as Map<String, dynamic>,
  ),
);

Map<String, dynamic> _$CompareToJson(Compare instance) => <String, dynamic>{
  'previous_day': instance.previousDay,
  'previous_week': instance.previousWeek,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data397.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data397 _$Data397FromJson(Map<String, dynamic> json) => Data397(
  session: json['session'] == null
      ? null
      : Session4.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data397ToJson(Data397 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};

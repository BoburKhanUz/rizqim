// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data410.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data410 _$Data410FromJson(Map<String, dynamic> json) => Data410(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data410ToJson(Data410 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data305.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data305 _$Data305FromJson(Map<String, dynamic> json) => Data305(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data305ToJson(Data305 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};

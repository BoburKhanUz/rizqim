// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data206.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data206 _$Data206FromJson(Map<String, dynamic> json) => Data206(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data206ToJson(Data206 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};

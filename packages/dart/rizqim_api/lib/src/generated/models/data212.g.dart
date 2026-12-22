// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data212.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data212 _$Data212FromJson(Map<String, dynamic> json) => Data212(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data212ToJson(Data212 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};

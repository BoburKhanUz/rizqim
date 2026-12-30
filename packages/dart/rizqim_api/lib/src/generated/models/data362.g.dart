// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data362.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data362 _$Data362FromJson(Map<String, dynamic> json) => Data362(
  packages: (json['packages'] as List<dynamic>)
      .map((e) => Packages2.fromJson(e as Map<String, dynamic>))
      .toList(),
  extras: (json['extras'] as List<dynamic>)
      .map((e) => Extras3.fromJson(e as Map<String, dynamic>))
      .toList(),
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls6.fromJson(e as Map<String, dynamic>))
      .toList(),
  settings: Settings7.fromJson(json['settings'] as Map<String, dynamic>),
  eventTypes: (json['event_types'] as List<dynamic>)
      .map((e) => EventTypes2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data362ToJson(Data362 instance) => <String, dynamic>{
  'packages': instance.packages,
  'extras': instance.extras,
  'halls': instance.halls,
  'settings': instance.settings,
  'event_types': instance.eventTypes,
};

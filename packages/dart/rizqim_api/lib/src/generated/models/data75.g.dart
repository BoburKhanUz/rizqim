// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data75.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data75 _$Data75FromJson(Map<String, dynamic> json) => Data75(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data75ToJson(Data75 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};

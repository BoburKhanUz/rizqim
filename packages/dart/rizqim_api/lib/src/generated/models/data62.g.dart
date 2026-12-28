// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data62.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data62 _$Data62FromJson(Map<String, dynamic> json) => Data62(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data62ToJson(Data62 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};

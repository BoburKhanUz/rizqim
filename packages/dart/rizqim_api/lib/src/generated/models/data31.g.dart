// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data31.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data31 _$Data31FromJson(Map<String, dynamic> json) => Data31(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data31ToJson(Data31 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};

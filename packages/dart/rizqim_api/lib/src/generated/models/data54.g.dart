// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data54.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data54 _$Data54FromJson(Map<String, dynamic> json) => Data54(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data54ToJson(Data54 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};

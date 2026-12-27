// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data32.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data32 _$Data32FromJson(Map<String, dynamic> json) => Data32(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data32ToJson(Data32 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};

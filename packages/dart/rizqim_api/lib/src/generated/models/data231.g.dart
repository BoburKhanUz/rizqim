// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data231.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data231 _$Data231FromJson(Map<String, dynamic> json) => Data231(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data231ToJson(Data231 instance) => <String, dynamic>{
  'halls': instance.halls,
};

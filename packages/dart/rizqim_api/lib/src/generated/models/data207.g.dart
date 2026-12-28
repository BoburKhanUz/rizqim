// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data207.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data207 _$Data207FromJson(Map<String, dynamic> json) => Data207(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data207ToJson(Data207 instance) => <String, dynamic>{
  'halls': instance.halls,
};

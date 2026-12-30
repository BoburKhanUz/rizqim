// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data230.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data230 _$Data230FromJson(Map<String, dynamic> json) => Data230(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data230ToJson(Data230 instance) => <String, dynamic>{
  'halls': instance.halls,
};

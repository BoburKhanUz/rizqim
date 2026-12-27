// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data328.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data328 _$Data328FromJson(Map<String, dynamic> json) => Data328(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data328ToJson(Data328 instance) => <String, dynamic>{
  'staff': instance.staff,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data327.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data327 _$Data327FromJson(Map<String, dynamic> json) => Data327(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data327ToJson(Data327 instance) => <String, dynamic>{
  'staff': instance.staff,
};

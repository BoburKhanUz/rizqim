// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data407.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data407 _$Data407FromJson(Map<String, dynamic> json) => Data407(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data407ToJson(Data407 instance) => <String, dynamic>{
  'staff': instance.staff,
};

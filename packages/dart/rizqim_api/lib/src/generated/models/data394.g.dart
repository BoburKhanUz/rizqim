// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data394.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data394 _$Data394FromJson(Map<String, dynamic> json) => Data394(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data394ToJson(Data394 instance) => <String, dynamic>{
  'staff': instance.staff,
};

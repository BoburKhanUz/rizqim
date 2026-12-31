// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data352.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data352 _$Data352FromJson(Map<String, dynamic> json) => Data352(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data352ToJson(Data352 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

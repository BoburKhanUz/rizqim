// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data385.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data385 _$Data385FromJson(Map<String, dynamic> json) => Data385(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data385ToJson(Data385 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

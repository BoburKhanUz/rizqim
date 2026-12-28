// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data332.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data332 _$Data332FromJson(Map<String, dynamic> json) => Data332(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data332ToJson(Data332 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};

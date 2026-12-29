// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data412.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data412 _$Data412FromJson(Map<String, dynamic> json) => Data412(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data412ToJson(Data412 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

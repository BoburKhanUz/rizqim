// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data415.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data415 _$Data415FromJson(Map<String, dynamic> json) => Data415(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data415ToJson(Data415 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data426.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data426 _$Data426FromJson(Map<String, dynamic> json) => Data426(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data426ToJson(Data426 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

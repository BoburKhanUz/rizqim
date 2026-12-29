// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data419.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data419 _$Data419FromJson(Map<String, dynamic> json) => Data419(
  account: Account2.fromJson(json['account'] as Map<String, dynamic>),
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries12.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data419ToJson(Data419 instance) => <String, dynamic>{
  'account': instance.account,
  'entries': instance.entries,
};

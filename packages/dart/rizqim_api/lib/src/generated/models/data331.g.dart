// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data331.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data331 _$Data331FromJson(Map<String, dynamic> json) => Data331(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta4.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data331ToJson(Data331 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
